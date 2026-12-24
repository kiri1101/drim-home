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

class SubscriptionService
{
    public function __construct(
        private FeatureGateService $featureGateService,
    ) {}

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
