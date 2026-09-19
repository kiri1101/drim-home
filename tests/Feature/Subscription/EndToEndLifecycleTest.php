<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\PaymentStatus;
use App\Enums\PlanAudience;
use App\Enums\SubscriptionStatus;
use App\Events\Subscriptions\SubscriptionExpiring;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use App\Services\Subscription\FeatureGateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * End-to-end lifecycle tests for Phase 11.
 *
 * Each test wires multiple subsystems together (signup → grants →
 * gate-service → soft paywall → CinetPay charge → webhook → reminder
 * command → admin CLI). Per-subsystem unit tests live in their own files;
 * these only verify the integration seams.
 */
function gateFor(User $user): FeatureGateService
{
    $service = app(FeatureGateService::class);
    $service->flush();

    return $service;
}

function mockCinetPayInit(): void
{
    Http::fake([
        '*/payment' => Http::response([
            'code' => '201',
            'data' => ['payment_url' => 'https://checkout.cinetpay.com/abc'],
        ], 200),
    ]);
}

function mockCinetPayAccepted(string $amount): void
{
    Http::fake([
        '*/payment' => Http::response([
            'code' => '201',
            'data' => ['payment_url' => 'https://checkout.cinetpay.com/abc'],
        ], 200),
        '*/payment/check' => Http::response([
            'data' => [
                'status' => 'ACCEPTED',
                'amount' => $amount,
                'payment_method' => 'MTN Mobile Money',
            ],
        ], 200),
    ]);
}

function signWebhookBody(array $payload): string
{
    return hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), (string) config('services.cinetpay.secret_key', ''));
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config()->set('services.cinetpay.secret_key', 'e2e-secret-key');
    config()->set('subscription.grace_days', 7);
});

it('signup → grant active → grant expires → grace → grace closed → locked', function () {
    $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Lifecycle',
        'last_name' => 'User',
        'email' => 'lifecycle@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();

    $user = User::query()->where('email', 'lifecycle@example.test')->firstOrFail();

    // 1. Right after signup — the Pro trial is active (#130: trials grant Pro,
    //    the highest tier on sale; renters get no trial).
    expect(gateFor($user)->effectivePlan($user, PlanAudience::AGENT)?->slug)->toBe('agent-pro');
    expect(gateFor($user)->isInGracePeriod($user, PlanAudience::AGENT))->toBeFalse();
    expect(gateFor($user)->limit($user, PlanAudience::AGENT, 'max_active_listings'))->toBe(-1);

    // 2. Travel past grant expiry into the grace window (day 31).
    $this->travel(31)->days();
    expect(gateFor($user)->effectivePlan($user, PlanAudience::AGENT)?->slug)->toBe('agent-pro');
    expect(gateFor($user)->isInGracePeriod($user, PlanAudience::AGENT))->toBeTrue();
    expect(gateFor($user)->graceUntil($user, PlanAudience::AGENT))->not->toBeNull();
    expect(gateFor($user)->limit($user, PlanAudience::AGENT, 'max_active_listings'))->toBe(-1);

    // 3. Travel past the grace window (grant expired 38 days ago, grace was 7).
    $this->travel(10)->days();
    expect(gateFor($user)->effectivePlan($user, PlanAudience::AGENT))->toBeNull();
    expect(gateFor($user)->isInGracePeriod($user, PlanAudience::AGENT))->toBeFalse();
    expect(gateFor($user)->graceUntil($user, PlanAudience::AGENT))->toBeNull();
    expect(gateFor($user)->limit($user, PlanAudience::AGENT, 'max_active_listings'))->toBe(0);
});

it('user in grace pays via CinetPay → webhook activates sub → grace clears', function () {
    $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Pay',
        'last_name' => 'Grace',
        'email' => 'pay-grace@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();

    $user = User::query()->where('email', 'pay-grace@example.test')->firstOrFail();
    // Stand in for the user clicking the emailed link — the platform is gated on
    // a confirmed address, so a real lifecycle passes through this step.
    $user->markEmailAsVerified();

    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();

    // Travel into the grace window (day 31).
    $this->travel(31)->days();
    expect(gateFor($user)->isInGracePeriod($user, PlanAudience::AGENT))->toBeTrue();

    mockCinetPayAccepted((string) $plan->price);

    // Subscribe — returns the redirect URL + pending payment uuid.
    $subscribeResponse = $this->actingAs($user)
        ->postJson("/api/v1/subscriptions/{$plan->uuid}/subscribe")
        ->assertStatus(202);

    $paymentUuid = $subscribeResponse->json('data.payment_transaction_id');
    $payment = PaymentTransaction::query()->where('uuid', $paymentUuid)->firstOrFail();

    // CinetPay calls back → webhook activates the sub.
    $payload = ['cpm_trans_id' => $payment->gateway_transaction_id];
    $this->postJson(route('api.v1.payments.webhook'), $payload, [
        'X-CinetPay-Signature' => signWebhookBody($payload),
    ])->assertOk();

    $payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::COMPLETED);

    $subscription = UserSubscription::query()->where('cinetpay_ref', $payment->gateway_transaction_id)->firstOrFail();
    expect($subscription->status)->toBe(SubscriptionStatus::ACTIVE);
    expect($subscription->user_id)->toBe($user->id);

    // SubscriptionResource reflects the new state — paid wins over grace.
    $current = $this->actingAs($user)
        ->getJson('/api/v1/subscriptions/current?audience=agent')
        ->assertOk();
    $current->assertJsonPath('data.is_in_grace_period', false);
    $current->assertJsonPath('data.effective_plan.slug', 'agent-pro');
    $current->assertJsonPath('data.paid_plan.slug', 'agent-pro');
});

it('webhook replay does not duplicate the subscription or reset ends_at', function () {
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();

    mockCinetPayAccepted((string) $plan->price);

    $subscribeResponse = $this->actingAs($user)
        ->postJson("/api/v1/subscriptions/{$plan->uuid}/subscribe")
        ->assertStatus(202);

    $payment = PaymentTransaction::query()
        ->where('uuid', $subscribeResponse->json('data.payment_transaction_id'))
        ->firstOrFail();

    $payload = ['cpm_trans_id' => $payment->gateway_transaction_id];
    $sig = signWebhookBody($payload);

    $this->postJson(route('api.v1.payments.webhook'), $payload, ['X-CinetPay-Signature' => $sig])->assertOk();

    $firstEndsAt = UserSubscription::query()
        ->where('cinetpay_ref', $payment->gateway_transaction_id)
        ->value('ends_at');

    // Replay the webhook some time later.
    $this->travel(5)->days();
    $this->postJson(route('api.v1.payments.webhook'), $payload, ['X-CinetPay-Signature' => $sig])->assertOk();

    $rows = UserSubscription::query()->where('cinetpay_ref', $payment->gateway_transaction_id)->get();
    expect($rows)->toHaveCount(1);
    expect($rows->first()->ends_at->equalTo($firstEndsAt))->toBeTrue();
});

it('activated sub enters the 3-day window → check-expiring fires SubscriptionExpiring', function () {
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-pro')->firstOrFail();

    mockCinetPayAccepted((string) $plan->price);

    $subscribeResponse = $this->actingAs($user)
        ->postJson("/api/v1/subscriptions/{$plan->uuid}/subscribe")
        ->assertStatus(202);
    $payment = PaymentTransaction::query()
        ->where('uuid', $subscribeResponse->json('data.payment_transaction_id'))
        ->firstOrFail();

    $payload = ['cpm_trans_id' => $payment->gateway_transaction_id];
    $this->postJson(route('api.v1.payments.webhook'), $payload, ['X-CinetPay-Signature' => signWebhookBody($payload)])->assertOk();

    // Travel to within the 3-day reminder window (sub ends 30d from purchase).
    $this->travel(28)->days();

    Event::fake([SubscriptionExpiring::class]);
    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    Event::assertDispatched(SubscriptionExpiring::class, function (SubscriptionExpiring $event) use ($user): bool {
        return $event->subscription->user_id === $user->id;
    });
});

it('referral signup gives both inviter and invitee a referral grant visible on /current', function () {
    $inviter = User::factory()->create();

    $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Friend',
        'last_name' => 'Of',
        'email' => 'invitee-e2e@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'referral_code' => $inviter->profile->referral_code,
    ])->assertCreated();

    $invitee = User::query()->where('email', 'invitee-e2e@example.test')->firstOrFail();
    // Stand in for the invitee clicking the emailed link before using the platform.
    $invitee->markEmailAsVerified();

    expect(UserGrant::query()
        ->where('user_id', $inviter->id)
        ->where('source', GrantSource::REFERRAL->value)
        ->count())->toBeGreaterThan(0);
    expect(UserGrant::query()
        ->where('user_id', $invitee->id)
        ->where('source', GrantSource::REFERRAL->value)
        ->count())->toBeGreaterThan(0);

    // Both users should see an effective plan via /subscriptions/current.
    $this->actingAs($inviter)
        ->getJson('/api/v1/subscriptions/current?audience=renter')
        ->assertOk()
        ->assertJsonPath('data.is_in_grace_period', false)
        ->assertJsonPath('data.paid_plan', null);

    $this->actingAs($invitee)
        ->getJson('/api/v1/subscriptions/current?audience=renter')
        ->assertOk()
        ->assertJsonPath('data.is_in_grace_period', false);
});

it('admin grants:issue → FeatureGateService picks up the granted plan immediately', function () {
    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'agent-premium')->firstOrFail();

    expect(gateFor($user)->effectivePlan($user, PlanAudience::AGENT))->toBeNull();

    $this->artisan('grants:issue', [
        'user' => $user->email,
        'plan' => $plan->slug,
        'days' => 14,
        '--reason' => 'e2e test',
    ])->assertSuccessful();

    expect(gateFor($user)->effectivePlan($user, PlanAudience::AGENT)?->slug)->toBe('agent-premium');
});
