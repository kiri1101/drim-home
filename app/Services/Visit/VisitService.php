<?php

declare(strict_types=1);

namespace App\Services\Visit;

use App\Enums\MarketActivityStatus;
use App\Enums\VisitStatus;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Lifecycle service for visits. Post-Phase 14 the platform no longer touches
 * transactional money — `visit_fee` is informational only and is settled
 * directly between renter and agent off-platform. Cancel/confirm/dispute fire
 * reputation events (wired in Phase 9), not escrow transactions.
 */
class VisitService
{
    /**
     * Book a visit. Pure scheduling — no payment flow. Visit_fee is copied
     * from the listing as informational metadata only.
     *
     * @param  array{market_activity_id: string, scheduled_at?: string|null}  $data
     */
    public function book(User $renter, array $data): Visit
    {
        $listing = MarketActivity::where('uuid', $data['market_activity_id'])->firstOrFail();

        $this->assertBookable($renter, $listing);

        return DB::transaction(function () use ($renter, $listing, $data): Visit {
            $visit = Visit::create([
                'market_activity_id' => $listing->id,
                'renter_id' => $renter->id,
                'agent_id' => $listing->user_id,
                'scheduled_at' => $data['scheduled_at'] ?? null,
                'visit_fee' => $listing->visit_fee,
                'status' => VisitStatus::PENDING,
            ]);

            return $visit->load([
                'marketActivity',
                'renter' => $this->renterWithTrustSignalsEagerLoader(),
                'agent',
            ]);
        }, attempts: 3);
    }

    /**
     * Agent or renter cancels a visit before completion.
     */
    public function cancel(Visit $visit, User $user): Visit
    {
        if ($user->id !== $visit->renter_id && $user->id !== $visit->agent_id) {
            throw new RuntimeException('You are not authorized to cancel this visit.');
        }

        if (! in_array($visit->status, [VisitStatus::PENDING, VisitStatus::SCHEDULED])) {
            throw new RuntimeException('Visit cannot be cancelled in its current state.');
        }

        return DB::transaction(function () use ($visit): Visit {
            /** @var Visit $visit */
            $visit = Visit::lockForUpdate()->find($visit->id);

            $visit->update(['status' => VisitStatus::CANCELLED]);

            return $visit->fresh([
                'marketActivity',
                'renter' => $this->renterWithTrustSignalsEagerLoader(),
                'agent',
            ]);
        }, attempts: 3);
    }

    /**
     * Either party confirms the visit happened.
     * If both have now confirmed, mark the visit COMPLETED.
     *
     * @param  array<string, mixed>  $data  Optional: latitude, longitude
     */
    public function confirm(Visit $visit, User $user, array $data = []): Visit
    {
        if (! in_array($visit->status, [VisitStatus::SCHEDULED, VisitStatus::PENDING])) {
            throw new RuntimeException('Visit cannot be confirmed in its current state.');
        }

        $isRenter = $user->id === $visit->renter_id;
        $isAgent = $user->id === $visit->agent_id;

        if (! $isRenter && ! $isAgent) {
            throw new RuntimeException('You are not a party to this visit.');
        }

        return DB::transaction(function () use ($visit, $isRenter, $isAgent, $data): Visit {
            /** @var Visit $visit */
            $visit = Visit::lockForUpdate()->find($visit->id);

            $updates = [];

            if ($isRenter) {
                if ($visit->renter_confirmed_at !== null) {
                    throw new RuntimeException('You have already confirmed this visit.');
                }
                $updates['renter_confirmed_at'] = now();
                if (isset($data['latitude'])) {
                    $updates['renter_latitude'] = $data['latitude'];
                }
                if (isset($data['longitude'])) {
                    $updates['renter_longitude'] = $data['longitude'];
                }
            }

            if ($isAgent) {
                if ($visit->agent_confirmed_at !== null) {
                    throw new RuntimeException('You have already confirmed this visit.');
                }
                $updates['agent_confirmed_at'] = now();
                if (isset($data['latitude'])) {
                    $updates['agent_latitude'] = $data['latitude'];
                }
                if (isset($data['longitude'])) {
                    $updates['agent_longitude'] = $data['longitude'];
                }

                if ($visit->status === VisitStatus::PENDING) {
                    $updates['status'] = VisitStatus::SCHEDULED;
                }
            }

            $renterConfirmed = $visit->renter_confirmed_at !== null || $isRenter;
            $agentConfirmed = $visit->agent_confirmed_at !== null || $isAgent;

            if ($renterConfirmed && $agentConfirmed) {
                $updates['status'] = VisitStatus::COMPLETED;
            }

            $visit->update($updates);

            return $visit->fresh([
                'marketActivity',
                'renter' => $this->renterWithTrustSignalsEagerLoader(),
                'agent',
            ]);
        }, attempts: 3);
    }

    /**
     * Renter disputes the visit. Reputation event side effects are wired in
     * Phase 9; for now this only flips the status.
     */
    public function dispute(Visit $visit, User $renter): Visit
    {
        if ($renter->id !== $visit->renter_id) {
            throw new RuntimeException('Only the renter can dispute a visit.');
        }

        if (! in_array($visit->status, [VisitStatus::PENDING, VisitStatus::SCHEDULED])) {
            throw new RuntimeException('Visit cannot be disputed in its current state.');
        }

        return DB::transaction(function () use ($visit): Visit {
            /** @var Visit $visit */
            $visit = Visit::lockForUpdate()->find($visit->id);

            $visit->update(['status' => VisitStatus::DISPUTED]);

            return $visit->fresh([
                'marketActivity',
                'renter' => $this->renterWithTrustSignalsEagerLoader(),
                'agent',
            ]);
        }, attempts: 3);
    }

    /**
     * List visits for a user (as renter or agent).
     *
     * Trust signals (trustScore, latestVerification, completed_visits_count)
     * are eager-loaded on the renter regardless of viewer — the resource layer
     * decides whether to expose them.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(User $user, array $filters = []): LengthAwarePaginator
    {
        $role = $filters['role'] ?? null;

        $query = Visit::query()->with([
            'marketActivity.property',
            'renter' => $this->renterWithTrustSignalsEagerLoader(),
            'agent',
        ]);

        if ($role === 'agent') {
            $query->where('agent_id', $user->id);
        } elseif ($role === 'renter') {
            $query->where('renter_id', $user->id);
        } else {
            $query->where(fn ($q) => $q->where('renter_id', $user->id)->orWhere('agent_id', $user->id));
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    /**
     * Eager-loader closure for the renter relation that pulls trustScore +
     * latestVerification and counts completed visits in a single subquery.
     * Shared between the list and show paths so both views surface the same
     * data to the agent.
     */
    public function renterWithTrustSignalsEagerLoader(): \Closure
    {
        return fn ($query) => $query
            ->with(['trustScore', 'latestVerification', 'profile'])
            ->withCount([
                'visitsAsRenter as completed_visits_count' => fn ($q) => $q->where('status', VisitStatus::COMPLETED->value),
            ]);
    }

    /**
     * Shared preconditions for booking. Country + listing-state + duplicate
     * guards. KYC gate (identity verification) lands in a subsequent commit.
     */
    private function assertBookable(User $renter, MarketActivity $listing): void
    {
        if ($listing->status !== MarketActivityStatus::ACTIVE) {
            throw new RuntimeException('Listing is not active.');
        }

        if ($listing->user_id === $renter->id) {
            throw new RuntimeException('Cannot book a visit on your own listing.');
        }

        $existingVisit = Visit::where('renter_id', $renter->id)
            ->where('market_activity_id', $listing->id)
            ->whereNotIn('status', [
                VisitStatus::CANCELLED->value,
                VisitStatus::COMPLETED->value,
                VisitStatus::EXPIRED->value,
            ])
            ->exists();

        if ($existingVisit) {
            throw new RuntimeException('You already have an active visit for this listing.');
        }

        $renter->loadMissing('profile');
        if ($renter->profile !== null
            && $listing->country_id !== null
            && $renter->profile->country_id !== $listing->country_id) {
            throw new RuntimeException('You cannot book a visit for a listing in a different country.');
        }
    }
}
