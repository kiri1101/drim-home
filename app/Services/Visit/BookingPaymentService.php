<?php

declare(strict_types=1);

namespace App\Services\Visit;

use App\Enums\BookingPaymentMethod;
use App\Enums\EscrowStatus;
use App\Enums\MarketActivityStatus;
use App\Enums\PaymentStatus;
use App\Enums\VisitStatus;
use App\Enums\WalletTransactionType;
use App\Models\MarketActivity;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Visit;
use App\Services\Wallet\PaymentService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Entry point for booking a visit. Replaces the old VisitService::book().
 *
 * Two payment paths:
 *  - `wallet` — synchronous debit from the renter's existing balance.
 *               Visit lands in PENDING/PAID before the HTTP response returns.
 *  - `gateway` — async. Visit is created in AWAITING_PAYMENT/PENDING_PAYMENT.
 *               Client is handed a payment URL; the CinetPay webhook triggers
 *               settle() which credits the wallet and atomically debits to
 *               escrow, flipping the Visit to PENDING/PAID. Abandoned visits
 *               are cancelled by the cleanup command after the configured
 *               timeout.
 *
 * Closed-loop wallet posture (Posture 1) is preserved: gateway funds always
 * land on the renter's wallet first, then escrow. They never settle directly
 * from gateway to escrow.
 */
class BookingPaymentService
{
    public function __construct(
        private EscrowService $escrowService,
        private WalletService $walletService,
        private PaymentService $paymentService,
    ) {}

    /**
     * Book a visit. Returns the visit plus an optional payment block
     * (non-null only on the gateway path).
     *
     * @param  array{market_activity_id: string, scheduled_at?: string|null, payment_method?: string|null, return_url?: string|null}  $data
     * @return array{visit: Visit, payment: array{url: string, transaction_uuid: string, expires_at: string}|null}
     */
    public function book(User $renter, array $data): array
    {
        $listing = MarketActivity::where('uuid', $data['market_activity_id'])->firstOrFail();

        $this->assertBookable($renter, $listing);

        $method = BookingPaymentMethod::tryFrom($data['payment_method'] ?? BookingPaymentMethod::WALLET->value)
            ?? BookingPaymentMethod::WALLET;

        return match ($method) {
            BookingPaymentMethod::WALLET => $this->bookViaWallet($renter, $listing, $data),
            BookingPaymentMethod::GATEWAY => $this->bookViaGateway($renter, $listing, $data),
        };
    }

    /**
     * Webhook completion hook. Called after the wallet credit lands so the
     * funds can be immediately debited into escrow and the Visit flipped to
     * PENDING/PAID.
     *
     * Idempotent: a second invocation for the same transaction (e.g. webhook
     * retry) finds the visit no longer in AWAITING_PAYMENT and no-ops cleanly.
     *
     * Must be called from inside the same DB transaction as the wallet credit
     * — PaymentService::handleWebhook owns the outer transaction and dispatches
     * here.
     */
    public function settle(PaymentTransaction $transaction): void
    {
        if ($transaction->purpose !== PaymentTransaction::PURPOSE_VISIT_BOOKING) {
            return;
        }

        if ($transaction->visit_id === null) {
            return;
        }

        /** @var Visit|null $visit */
        $visit = Visit::lockForUpdate()->find($transaction->visit_id);

        if ($visit === null) {
            return;
        }

        if ($visit->status !== VisitStatus::AWAITING_PAYMENT) {
            // Visit was cancelled or already settled. The wallet credit stands
            // on its own — renter ends up with the topped-up amount on their
            // wallet, refundable via the closed-loop refund flow (D3).
            return;
        }

        $transaction->loadMissing('wallet');
        $this->walletService->debit(
            wallet: $transaction->wallet,
            amount: (float) $transaction->amount,
            type: WalletTransactionType::ESCROW_HOLD,
            description: "Visit fee held for visit #{$visit->uuid}",
            reference: $visit,
        );

        $escrowHours = (int) config('visits.escrow_deadline_hours');
        $visit->update([
            'status' => VisitStatus::PENDING,
            'escrow_status' => EscrowStatus::PAID,
            'escrow_deadline_at' => $visit->scheduled_at
                ? $visit->scheduled_at->copy()->addHours($escrowHours)
                : null,
        ]);
    }

    /**
     * Cancel an AWAITING_PAYMENT visit and its linked PaymentTransaction.
     * Called by the cleanup command and by VisitService::cancel for visits
     * that never received a gateway settlement.
     *
     * No escrow refund — nothing was ever debited to escrow.
     */
    public function cancelAbandoned(Visit $visit): void
    {
        DB::transaction(function () use ($visit): void {
            /** @var Visit|null $locked */
            $locked = Visit::lockForUpdate()->find($visit->id);

            if ($locked === null || $locked->status !== VisitStatus::AWAITING_PAYMENT) {
                return;
            }

            $locked->update([
                'status' => VisitStatus::CANCELLED,
                'escrow_status' => EscrowStatus::CANCELLED,
            ]);

            PaymentTransaction::where('visit_id', $locked->id)
                ->whereIn('status', [PaymentStatus::PENDING, PaymentStatus::PROCESSING])
                ->update(['status' => PaymentStatus::CANCELLED]);
        }, attempts: 3);
    }

    /**
     * Shared preconditions for both payment paths.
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

    /**
     * Synchronous wallet-funded booking. Same behavior the platform shipped
     * with in Phase 6 — Visit lands PENDING/PAID inside one transaction.
     *
     * @param  array<string, mixed>  $data
     * @return array{visit: Visit, payment: null}
     */
    private function bookViaWallet(User $renter, MarketActivity $listing, array $data): array
    {
        $listing->loadMissing('currency');
        $renterWallet = $this->walletService->getOrCreateWallet($renter, $listing->currency);
        $visitFee = (string) $listing->visit_fee;
        $escrowHours = (int) config('visits.escrow_deadline_hours');

        $visit = DB::transaction(function () use ($renter, $listing, $data, $renterWallet, $visitFee, $escrowHours) {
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

        return ['visit' => $visit, 'payment' => null];
    }

    /**
     * Gateway-funded booking. Visit is created in AWAITING_PAYMENT; the renter
     * is handed a payment URL. The webhook will call settle() to complete the
     * flow.
     *
     * @param  array<string, mixed>  $data
     * @return array{visit: Visit, payment: array{url: string, transaction_uuid: string, expires_at: string}}
     */
    private function bookViaGateway(User $renter, MarketActivity $listing, array $data): array
    {
        $listing->loadMissing('currency');
        $visitFee = (string) $listing->visit_fee;

        $visit = DB::transaction(function () use ($renter, $listing, $data, $visitFee) {
            return Visit::create([
                'market_activity_id' => $listing->id,
                'renter_id' => $renter->id,
                'agent_id' => $listing->user_id,
                'scheduled_at' => $data['scheduled_at'] ?? null,
                'visit_fee' => $visitFee,
                'currency_id' => $listing->currency_id,
                'status' => VisitStatus::AWAITING_PAYMENT,
                'escrow_status' => EscrowStatus::PENDING_PAYMENT,
                // escrow_deadline_at is set at settle() time, anchored on
                // scheduled_at + escrow_deadline_hours.
            ])->load(['marketActivity', 'renter', 'agent']);
        }, attempts: 3);

        $payment = $this->paymentService->initializeVisitBookingPayment(
            $renter,
            $visit,
            $data['return_url'] ?? null,
        );

        $expiresAt = now()
            ->addMinutes((int) config('visits.payment_timeout_minutes'))
            ->toIso8601String();

        return [
            'visit' => $visit,
            'payment' => [
                'url' => $payment['payment_url'],
                'transaction_uuid' => $payment['payment_transaction_id'],
                'expires_at' => $expiresAt,
            ],
        ];
    }
}
