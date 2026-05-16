<?php

declare(strict_types=1);

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function mockCinetPaySuccess(): void
{
    Http::fake([
        '*/payment' => Http::response([
            'code' => '201',
            'data' => [
                'payment_url' => 'https://checkout.cinetpay.com/abc',
                'payment_token' => 'TOKEN-XYZ',
            ],
        ], 200),
    ]);
}

it('rejects unauthenticated callers', function () {
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();

    $this->postJson("/api/v1/subscriptions/{$plan->uuid}/subscribe")
        ->assertUnauthorized();
});

it('rejects free plans', function () {
    mockCinetPaySuccess();
    $user = User::factory()->create();
    $freePlan = Plan::query()->where('slug', 'agent-free')->firstOrFail();

    $this->actingAs($user)
        ->postJson("/api/v1/subscriptions/{$freePlan->uuid}/subscribe")
        ->assertStatus(422)
        ->assertJsonPath('code', 'PLAN_NOT_PURCHASABLE');

    Http::assertNothingSent();
});

it('rejects inactive plans', function () {
    mockCinetPaySuccess();
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();
    $plan->update(['is_active' => false]);

    $this->actingAs($user)
        ->postJson("/api/v1/subscriptions/{$plan->uuid}/subscribe")
        ->assertStatus(422)
        ->assertJsonPath('code', 'PLAN_NOT_AVAILABLE');

    Http::assertNothingSent();
});

it('fails with PROFILE_COUNTRY_REQUIRED when the user has no profile', function () {
    mockCinetPaySuccess();
    $user = User::factory()->create();
    $user->profile->forceDelete();
    $user->unsetRelation('profile');
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();

    $this->actingAs($user)
        ->postJson("/api/v1/subscriptions/{$plan->uuid}/subscribe")
        ->assertStatus(422)
        ->assertJsonPath('code', 'PROFILE_COUNTRY_REQUIRED');
});

it('returns the CinetPay redirect URL and writes a pending payment_transaction', function () {
    mockCinetPaySuccess();
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();

    $response = $this->actingAs($user)
        ->postJson("/api/v1/subscriptions/{$plan->uuid}/subscribe")
        ->assertStatus(202)
        ->assertJsonStructure([
            'data' => ['payment_url', 'payment_transaction_id'],
        ])
        ->assertJsonPath('data.payment_url', 'https://checkout.cinetpay.com/abc');

    $paymentUuid = $response->json('data.payment_transaction_id');

    $payment = PaymentTransaction::query()->where('uuid', $paymentUuid)->firstOrFail();
    expect($payment->user_id)->toBe($user->id);
    expect($payment->plan_id)->toBe($plan->id);
    expect($payment->purpose)->toBe(PaymentPurpose::SUBSCRIPTION_CHARGE);
    expect($payment->status)->toBe(PaymentStatus::PROCESSING);
    expect($payment->gateway_transaction_id)->toStartWith('DH-');
});

it('marks the payment FAILED and 502s when CinetPay rejects the request', function () {
    Http::fake([
        '*/payment' => Http::response([
            'code' => '400',
            'message' => 'BAD_REQUEST',
        ], 200),
    ]);

    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();

    $this->actingAs($user)
        ->postJson("/api/v1/subscriptions/{$plan->uuid}/subscribe")
        ->assertStatus(502)
        ->assertJsonPath('code', 'PAYMENT_INITIALIZATION_FAILED');

    $payment = PaymentTransaction::query()->where('user_id', $user->id)->firstOrFail();
    expect($payment->status)->toBe(PaymentStatus::FAILED);
});

it('uses the configured frontend host as return URL when caller passes a foreign host', function () {
    mockCinetPaySuccess();
    config()->set('app.frontend_url', 'https://app.example.test');

    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();

    $this->actingAs($user)
        ->postJson("/api/v1/subscriptions/{$plan->uuid}/subscribe", [
            'return_url' => 'https://attacker.example/steal',
        ])
        ->assertStatus(202);

    Http::assertSent(function ($request) {
        return str_starts_with((string) ($request['return_url'] ?? ''), 'https://app.example.test');
    });
});
