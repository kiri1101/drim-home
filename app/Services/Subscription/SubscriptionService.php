<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\PaymentTransaction;
use App\Models\UserSubscription;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Orchestrates `user_subscriptions` lifecycle. Today: activates a row when
 * the payment webhook reports a successful charge. Phase 11.6+ will add
 * renewal flows; auto-renew is deferred until tokenized payments land.
 */
class SubscriptionService
{
    public function __construct(
        private FeatureGateService $featureGateService,
    ) {}

    /**
     * Activate a paid subscription from a completed PaymentTransaction.
     *
     * Idempotent on `user_subscriptions.cinetpay_ref` (unique-indexed): a
     * repeat call with the same gateway transaction id returns the existing
     * row rather than creating a duplicate. Per-user FeatureGateService cache
     * is flushed so the next `effectivePlan` lookup in the same request sees
     * the new subscription.
     */
    public function activateFromPayment(PaymentTransaction $payment): UserSubscription
    {
        if ($payment->status !== PaymentStatus::COMPLETED) {
            throw new RuntimeException("Cannot activate subscription from a non-completed payment ({$payment->status->value}).");
        }

        if ($payment->purpose !== PaymentPurpose::SUBSCRIPTION_CHARGE) {
            throw new RuntimeException("Cannot activate subscription from a payment with purpose {$payment->purpose->value}.");
        }

        if ($payment->plan_id === null) {
            throw new RuntimeException('Subscription-charge payment is missing plan_id — cannot activate.');
        }

        $payment->loadMissing('plan');
        $plan = $payment->plan;

        if ($plan === null) {
            throw new RuntimeException("Plan {$payment->plan_id} could not be loaded for payment {$payment->uuid}.");
        }

        $existing = UserSubscription::query()
            ->where('cinetpay_ref', $payment->gateway_transaction_id)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $startedAt = Carbon::now();
        $endsAt = $startedAt->copy()->addDays($plan->billing_period->days());

        $subscription = UserSubscription::create([
            'user_id' => $payment->user_id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::ACTIVE,
            'started_at' => $startedAt,
            'ends_at' => $endsAt,
            'cinetpay_ref' => $payment->gateway_transaction_id,
        ]);

        $this->featureGateService->flush();

        return $subscription;
    }
}
