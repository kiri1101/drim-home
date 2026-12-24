<?php

declare(strict_types=1);

namespace App\Services\Visit;

use App\Enums\MarketActivityStatus;
use App\Enums\VisitStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class VisitService
{
    public function book(User $renter, array $data): Visit
    {
        $listing = MarketActivity::where('uuid', $data['market_activity_id'])->firstOrFail();

        return DB::transaction(function () use ($renter, $listing, $data): Visit {
            User::whereKey($renter->id)->lockForUpdate()->first();

            $this->assertBookable($renter, $listing);

            try {
                $visit = Visit::create([
                    'market_activity_id' => $listing->id,
                    'renter_id' => $renter->id,
                    'agent_id' => $listing->user_id,
                    'scheduled_at' => $data['scheduled_at'],
                    'visit_fee' => $listing->visit_fee,
                    'status' => VisitStatus::PENDING,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new BusinessRuleException('You already have an active visit for this listing.', 'DUPLICATE_ACTIVE_VISIT');
            }

            return $visit->load([
                'marketActivity',
                'renter' => $this->renterWithTrustSignalsEagerLoader(),
                'agent',
            ]);
        }, attempts: 3);
    }

    public function cancel(Visit $visit): Visit
    {
        return DB::transaction(function () use ($visit): Visit {
            $visit = Visit::lockForUpdate()->find($visit->id);

            if (! in_array($visit->status, [VisitStatus::PENDING, VisitStatus::SCHEDULED])) {
                throw new BusinessRuleException('Visit cannot be cancelled in its current state.', 'VISIT_NOT_CANCELLABLE');
            }

            $visit->update(['status' => VisitStatus::CANCELLED]);

            return $visit->fresh([
                'marketActivity',
                'renter' => $this->renterWithTrustSignalsEagerLoader(),
                'agent',
            ]);
        }, attempts: 3);
    }

    public function accept(Visit $visit): Visit
    {
        return DB::transaction(function () use ($visit): Visit {
            $visit = Visit::lockForUpdate()->find($visit->id);

            if ($visit->status !== VisitStatus::PENDING) {
                throw new BusinessRuleException('Only a pending visit request can be accepted.', 'VISIT_NOT_ACCEPTABLE');
            }

            if ($visit->scheduled_at === null || ! $visit->scheduled_at->isFuture()) {
                throw new BusinessRuleException('This visit\'s time has passed. Cancel it so the renter can book a new time.', 'VISIT_TIME_PASSED');
            }

            $visit->update(['status' => VisitStatus::SCHEDULED]);

            return $visit->fresh([
                'marketActivity',
                'renter' => $this->renterWithTrustSignalsEagerLoader(),
                'agent',
            ]);
        }, attempts: 3);
    }

    public function confirm(Visit $visit, User $user, array $data = []): Visit
    {
        if ($visit->status !== VisitStatus::SCHEDULED) {
            throw new BusinessRuleException('Visit cannot be confirmed in its current state.', 'VISIT_NOT_CONFIRMABLE');
        }

        $isRenter = $user->id === $visit->renter_id;
        $isAgent = $user->id === $visit->agent_id;

        return DB::transaction(function () use ($visit, $isRenter, $isAgent, $data): Visit {
            $visit = Visit::lockForUpdate()->find($visit->id);

            if ($visit->status !== VisitStatus::SCHEDULED) {
                throw new BusinessRuleException('Visit cannot be confirmed in its current state.', 'VISIT_NOT_CONFIRMABLE');
            }

            if ($visit->scheduled_at === null || $visit->scheduled_at->isFuture()) {
                throw new BusinessRuleException('You can confirm attendance once the visit time has arrived.', 'VISIT_NOT_STARTED');
            }

            $updates = [];

            if ($isRenter) {
                if ($visit->renter_confirmed_at !== null) {
                    throw new BusinessRuleException('You have already confirmed this visit.', 'VISIT_ALREADY_CONFIRMED');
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
                    throw new BusinessRuleException('You have already confirmed this visit.', 'VISIT_ALREADY_CONFIRMED');
                }
                $updates['agent_confirmed_at'] = now();
                if (isset($data['latitude'])) {
                    $updates['agent_latitude'] = $data['latitude'];
                }
                if (isset($data['longitude'])) {
                    $updates['agent_longitude'] = $data['longitude'];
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

    public function dispute(Visit $visit): Visit
    {
        return DB::transaction(function () use ($visit): Visit {
            $visit = Visit::lockForUpdate()->find($visit->id);

            if (! in_array($visit->status, [VisitStatus::PENDING, VisitStatus::SCHEDULED])) {
                throw new BusinessRuleException('Visit cannot be disputed in its current state.', 'VISIT_NOT_DISPUTABLE');
            }

            $visit->update(['status' => VisitStatus::DISPUTED]);

            return $visit->fresh([
                'marketActivity',
                'renter' => $this->renterWithTrustSignalsEagerLoader(),
                'agent',
            ]);
        }, attempts: 3);
    }

    public function listForUser(User $user, array $filters = []): LengthAwarePaginator
    {
        $role = $filters['role'] ?? null;

        $query = Visit::query()->with([
            'marketActivity.property',
            'marketActivity.currency',
            'marketActivity.country',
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

    public function renterWithTrustSignalsEagerLoader(): \Closure
    {
        return fn ($query) => $query
            ->with(['trustScore', 'latestVerification', 'profile'])
            ->withCount([
                'visitsAsRenter as completed_visits_count' => fn ($q) => $q->where('status', VisitStatus::COMPLETED->value),
            ]);
    }

    private function assertBookable(User $renter, MarketActivity $listing): void
    {
        if ($listing->status !== MarketActivityStatus::ACTIVE) {
            throw new BusinessRuleException('Listing is not active.', 'LISTING_NOT_ACTIVE');
        }

        if ($listing->user_id === $renter->id) {
            throw new BusinessRuleException('Cannot book a visit on your own listing.', 'CANNOT_BOOK_OWN_LISTING');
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
            throw new BusinessRuleException('You already have an active visit for this listing.', 'DUPLICATE_ACTIVE_VISIT');
        }

        $renter->loadMissing('profile');
        if ($renter->profile !== null
            && $listing->country_id !== null
            && $renter->profile->country_id !== $listing->country_id) {
            throw new BusinessRuleException('You cannot book a visit for a listing in a different country.', 'CROSS_COUNTRY_BOOKING');
        }

        $this->assertPendingThreshold($renter);
    }

    private function assertPendingThreshold(User $renter): void
    {
        $threshold = (int) platform_setting('visits.max_concurrent_pending');

        $pendingCount = Visit::where('renter_id', $renter->id)
            ->whereIn('status', [
                VisitStatus::PENDING->value,
                VisitStatus::SCHEDULED->value,
            ])
            ->count();

        if ($pendingCount >= $threshold) {
            throw new HttpResponseException(
                response()->json([
                    'message' => "You have too many pending visit requests (limit: {$threshold}). Resolve one before booking another.",
                    'code' => 'TOO_MANY_PENDING_VISITS',
                ], 429),
            );
        }
    }
}
