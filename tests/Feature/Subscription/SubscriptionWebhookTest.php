<?php

declare(strict_types=1);

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function signWebhook(array $payload): string
{
    $secret = (string) config('services.cinetpay.secret_key', '');

    return hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), $secret);
}

function pendingPaymentFor(User $user, Plan $plan, string $txId, ?string $amount = null): PaymentTransaction
{
    return PaymentTransaction::factory()->create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'currency_id' => $plan->currency_id,
        'gateway_transaction_id' => $txId,
        'purpose' => PaymentPurpose::SUBSCRIPTION_CHARGE,
        'amount' => $amount ?? $plan->price,
        'status' => PaymentStatus::PROCESSING,
    ]);
}

beforeEach(function () {
    config()->set('services.cinetpay.secret_key', 'test-secret-key');
});

it('rejects requests without a valid signature', function () {
    $payload = ['cpm_trans_id' => 'DH-NOPE'];

    $this->postJson(route('api.v1.payments.webhook'), $payload, [
        'X-CinetPay-Signature' => 'totally-wrong',
    ])->assertStatus(403);
});

it('activates a UserSubscription on a verified ACCEPTED webhook', function () {
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();
    $txId = 'DH-TX1';
    $payment = pendingPaymentFor($user, $plan, $txId);

    Http::fake([
        '*/payment/check' => Http::response([
            'data' => [
                'status' => 'ACCEPTED',
                'amount' => (string) $payment->amount,
                'payment_method' => 'MTN Mobile Money',
            ],
        ], 200),
    ]);

    $payload = ['cpm_trans_id' => $txId];

    $this->postJson(route('api.v1.payments.webhook'), $payload, [
        'X-CinetPay-Signature' => signWebhook($payload),
    ])->assertOk();

    $payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::COMPLETED);

    $subscription = UserSubscription::query()
        ->where('cinetpay_ref', $txId)
        ->firstOrFail();
    expect($subscription->status)->toBe(SubscriptionStatus::ACTIVE);
    expect($subscription->user_id)->toBe($user->id);
    expect($subscription->plan_id)->toBe($plan->id);
    expect($subscription->ends_at->greaterThan(now()))->toBeTrue();
});

it('is idempotent — a second webhook for the same transaction does not create a duplicate subscription', function () {
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();
    $txId = 'DH-TX2';
    pendingPaymentFor($user, $plan, $txId);

    Http::fake([
        '*/payment/check' => Http::response([
            'data' => [
                'status' => 'ACCEPTED',
                'amount' => '5000.00',
                'payment_method' => 'MTN Mobile Money',
            ],
        ], 200),
    ]);

    $payload = ['cpm_trans_id' => $txId];
    $signature = signWebhook($payload);

    $this->postJson(route('api.v1.payments.webhook'), $payload, ['X-CinetPay-Signature' => $signature])->assertOk();
    $this->postJson(route('api.v1.payments.webhook'), $payload, ['X-CinetPay-Signature' => $signature])->assertOk();

    expect(UserSubscription::query()->where('cinetpay_ref', $txId)->count())->toBe(1);
});

it('marks payment FAILED and skips subscription activation when amounts mismatch', function () {
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();
    $txId = 'DH-TX3';
    pendingPaymentFor($user, $plan, $txId, '5000.00');

    Http::fake([
        '*/payment/check' => Http::response([
            'data' => [
                'status' => 'ACCEPTED',
                'amount' => '100.00',
                'payment_method' => 'MTN Mobile Money',
            ],
        ], 200),
    ]);

    $payload = ['cpm_trans_id' => $txId];
    $this->postJson(route('api.v1.payments.webhook'), $payload, ['X-CinetPay-Signature' => signWebhook($payload)])->assertOk();

    $payment = PaymentTransaction::query()->where('gateway_transaction_id', $txId)->firstOrFail();
    expect($payment->status)->toBe(PaymentStatus::FAILED);
    expect(UserSubscription::query()->where('cinetpay_ref', $txId)->exists())->toBeFalse();
});

it('records FAILED status when gateway reports REFUSED', function () {
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();
    $txId = 'DH-TX4';
    pendingPaymentFor($user, $plan, $txId);

    Http::fake([
        '*/payment/check' => Http::response([
            'data' => [
                'status' => 'REFUSED',
                'amount' => (string) $plan->price,
            ],
        ], 200),
    ]);

    $payload = ['cpm_trans_id' => $txId];
    $this->postJson(route('api.v1.payments.webhook'), $payload, ['X-CinetPay-Signature' => signWebhook($payload)])->assertOk();

    $payment = PaymentTransaction::query()->where('gateway_transaction_id', $txId)->firstOrFail();
    expect($payment->status)->toBe(PaymentStatus::FAILED);
    expect(UserSubscription::query()->where('cinetpay_ref', $txId)->exists())->toBeFalse();
});

it('silently ignores webhooks for unknown transactions', function () {
    Http::fake();

    $payload = ['cpm_trans_id' => 'DH-UNKNOWN'];
    $this->postJson(route('api.v1.payments.webhook'), $payload, ['X-CinetPay-Signature' => signWebhook($payload)])->assertOk();

    Http::assertNothingSent();
    expect(UserSubscription::query()->count())->toBe(0);
});

it('uses the plan billing_period to compute ends_at', function () {
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();
    $txId = 'DH-TX5';
    pendingPaymentFor($user, $plan, $txId);

    Http::fake([
        '*/payment/check' => Http::response([
            'data' => [
                'status' => 'ACCEPTED',
                'amount' => (string) $plan->price,
                'payment_method' => 'VISA',
            ],
        ], 200),
    ]);

    $payload = ['cpm_trans_id' => $txId];
    $this->postJson(route('api.v1.payments.webhook'), $payload, ['X-CinetPay-Signature' => signWebhook($payload)])->assertOk();

    $subscription = UserSubscription::query()->where('cinetpay_ref', $txId)->firstOrFail();
    $expectedDays = $plan->billing_period->days();
    expect((int) floor($subscription->started_at->diffInDays($subscription->ends_at, absolute: true)))->toBe($expectedDays);
});
