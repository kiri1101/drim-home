<?php

declare(strict_types=1);

namespace App\Services\Visit;

use App\Enums\EscrowStatus;
use App\Enums\MarketActivityStatus;
use App\Enums\VisitStatus;
use App\Models\MarketActivity;
use App\Models\User;
use App\Models\Visit;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class VisitService
{
    public function __construct(
        private EscrowService $escrowService,
        private WalletService $walletService,
    ) {}

    /**
     * Renter books a visit on an active listing.
     * Holds visit fee from renter's wallet as escrow.
     *
     * @param  array<string, mixed>  $data
     */
    public function book(User $renter, array $data): Visit
    {
        $listing = MarketActivity::where('uuid', $data['market_activity_id'])->firstOrFail();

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

        // Renter and listing must be in the same country. CinetPay is country-
        // scoped and our payout/refund rails assume a single fiat per visit;
        // until cross-border settlement is designed we hard-block the case.
        $renter->loadMissing('profile');
        if ($renter->profile !== null
            && $listing->country_id !== null
            && $renter->profile->country_id !== $listing->country_id) {
            throw new RuntimeException('You cannot book a visit for a listing in a different country.');
        }

        // Fee + currency are agent-set per listing (D2). Server is the source
        // of truth — renter does not echo the fee in the booking request.
        $listing->loadMissing('currency');
        $renterWallet = $this->walletService->getOrCreateWallet($renter, $listing->currency);
        $visitFee = (string) $listing->visit_fee;
        $escrowHours = (int) config('visits.escrow_deadline_hours');

        return DB::transaction(function () use ($renter, $listing, $data, $renterWallet, $visitFee, $escrowHours) {
            $scheduledAt = $data['scheduled_at'] ?? null;

            $visit = Visit::create([
                'market_activity_id' => $listing->id,
                'renter_id' => $renter->id,
                'agent_id' => $listing->user_id,
                'scheduled_at' => $scheduledAt,
                'visit_fee' => $visitFee,
                'currency_id' => $listing->currency_id,
                'status' => VisitStatus::PENDING,
                'escrow_status' => EscrowStatus::PENDING_PAYMENT,
                'escrow_deadline_at' => $scheduledAt
                    ? now()->parse($scheduledAt)->addHours($escrowHours)
                    : null,
            ]);

            $this->escrowService->hold($renterWallet, $visit);

            $visit->update(['escrow_status' => EscrowStatus::PAID]);

            return $visit->load(['marketActivity', 'renter', 'agent']);
        }, attempts: 3);
    }

    /**
     * Agent or renter cancels a visit (pre-visit only).
     * Refunds escrow to renter.
     */
    public function cancel(Visit $visit, User $user): Visit
    {
        if (! in_array($visit->status, [VisitStatus::PENDING, VisitStatus::SCHEDULED])) {
            throw new RuntimeException('Visit cannot be cancelled in its current state.');
        }

        if (! in_array($visit->escrow_status, [EscrowStatus::PAID, EscrowStatus::CONFIRMED])) {
            throw new RuntimeException('Escrow is not in a cancellable state.');
        }

        if ($user->id !== $visit->renter_id && $user->id !== $visit->agent_id) {
            throw new RuntimeException('You are not authorized to cancel this visit.');
        }

        return DB::transaction(function () use ($visit) {
            /** @var Visit $visit */
            $visit = Visit::lockForUpdate()->find($visit->id);

            $this->escrowService->refund($visit);

            $visit->update([
                'status' => VisitStatus::CANCELLED,
                'escrow_status' => EscrowStatus::CANCELLED,
            ]);

            return $visit->fresh(['marketActivity', 'renter', 'agent']);
        }, attempts: 3);
    }

    /**
     * Either party confirms the visit happened.
     * If both have now confirmed, release escrow immediately.
     *
     * @param  array<string, mixed>  $data  Optional: latitude, longitude
     */
    public function confirm(Visit $visit, User $user, array $data = []): Visit
    {
        if (! in_array($visit->status, [VisitStatus::SCHEDULED, VisitStatus::PENDING])) {
            throw new RuntimeException('Visit cannot be confirmed in its current state.');
        }

        if (! in_array($visit->escrow_status, [EscrowStatus::PAID, EscrowStatus::CONFIRMED])) {
            throw new RuntimeException('Escrow is not in a confirmable state.');
        }

        $isRenter = $user->id === $visit->renter_id;
        $isAgent = $user->id === $visit->agent_id;

        if (! $isRenter && ! $isAgent) {
            throw new RuntimeException('You are not a party to this visit.');
        }

        return DB::transaction(function () use ($visit, $isRenter, $isAgent, $data) {
            /** @var Visit $visit */
            $visit = Visit::lockForUpdate()->find($visit->id);

            $updates = ['escrow_status' => EscrowStatus::CONFIRMED];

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

                // Agent confirming moves status to SCHEDULED if still PENDING
                if ($visit->status === VisitStatus::PENDING) {
                    $updates['status'] = VisitStatus::SCHEDULED;
                    if (! $visit->escrow_deadline_at && $visit->scheduled_at) {
                        $updates['escrow_deadline_at'] = $visit->scheduled_at->copy()->addHours((int) config('visits.escrow_deadline_hours'));
                    }
                }
            }

            // Check if both parties have now confirmed
            $renterConfirmed = $visit->renter_confirmed_at !== null || $isRenter;
            $agentConfirmed = $visit->agent_confirmed_at !== null || $isAgent;

            if ($renterConfirmed && $agentConfirmed) {
                $this->escrowService->release($visit);
                $updates['status'] = VisitStatus::COMPLETED;
                $updates['escrow_status'] = EscrowStatus::COMPLETED;
            }

            $visit->update($updates);

            return $visit->fresh(['marketActivity', 'renter', 'agent']);
        }, attempts: 3);
    }

    /**
     * Renter disputes the visit (escrow frozen).
     */
    public function dispute(Visit $visit, User $renter): Visit
    {
        if ($renter->id !== $visit->renter_id) {
            throw new RuntimeException('Only the renter can dispute a visit.');
        }

        if (! in_array($visit->escrow_status, [EscrowStatus::PAID, EscrowStatus::CONFIRMED])) {
            throw new RuntimeException('Escrow is not in a disputable state.');
        }

        return DB::transaction(function () use ($visit) {
            /** @var Visit $visit */
            $visit = Visit::lockForUpdate()->find($visit->id);

            $visit->update([
                'status' => VisitStatus::DISPUTED,
                'escrow_status' => EscrowStatus::DISPUTED,
            ]);

            return $visit->fresh(['marketActivity', 'renter', 'agent']);
        }, attempts: 3);
    }

    /**
     * List visits for a user (as renter or agent).
     *
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(User $user, array $filters = []): LengthAwarePaginator
    {
        $role = $filters['role'] ?? null;

        $query = Visit::query()
            ->with(['marketActivity.property', 'renter', 'agent']);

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
}
