<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\PlanAudience;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use App\Services\Subscription\FeatureGateService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function gateForGrace(): FeatureGateService
{
    return app(FeatureGateService::class);
}

function planId(string $slug): int
{
    return Plan::query()->where('slug', $slug)->value('id');
}

it('flags grace when an active grant expired one day ago', function () {
    config()->set('subscription.grace_days', 7);
    $user = User::factory()->create();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('renter-premium'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(31),
        'expires_at' => now()->subDay(),
    ]);

    expect(gateForGrace()->isInGracePeriod($user, PlanAudience::RENTER))->toBeTrue();
    expect(gateForGrace()->effectivePlan($user, PlanAudience::RENTER)?->slug)->toBe('renter-premium');
});

it('exposes grace_until at expires_at + grace_days', function () {
    config()->set('subscription.grace_days', 7);
    $user = User::factory()->create();

    $expiry = now()->subDay()->startOfSecond();
    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('renter-premium'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(31),
        'expires_at' => $expiry,
    ]);

    expect(gateForGrace()->graceUntil($user, PlanAudience::RENTER)?->toIso8601String())
        ->toBe($expiry->copy()->addDays(7)->toIso8601String());
});

it('hard-locks the plan after the grace window closes', function () {
    config()->set('subscription.grace_days', 7);
    $user = User::factory()->create();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('renter-premium'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(60),
        'expires_at' => now()->subDays(10),
    ]);

    expect(gateForGrace()->effectivePlan($user, PlanAudience::RENTER))->toBeNull();
    expect(gateForGrace()->isInGracePeriod($user, PlanAudience::RENTER))->toBeFalse();
    expect(gateForGrace()->graceUntil($user, PlanAudience::RENTER))->toBeNull();
});

it('lets can() and limit() respond as if active during grace', function () {
    config()->set('subscription.grace_days', 7);
    $user = User::factory()->create();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('agent-premium'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(31),
        'expires_at' => now()->subDay(),
    ]);

    expect(gateForGrace()->can($user, PlanAudience::AGENT, 'featured_placement'))->toBeTrue();
    expect(gateForGrace()->limit($user, PlanAudience::AGENT, 'max_active_listings'))->toBe(-1);
});

it('prefers active plan over grace plan when both exist', function () {
    config()->set('subscription.grace_days', 7);
    $user = User::factory()->create();

    // Expired grant within grace — would otherwise resolve as grace.
    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('renter-premium'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(31),
        'expires_at' => now()->subDay(),
    ]);

    // Active lower-tier subscription — wins because it is currently live.
    UserSubscription::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('renter-explorer'),
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now(),
        'ends_at' => now()->addDays(30),
    ]);

    expect(gateForGrace()->effectivePlan($user, PlanAudience::RENTER)?->slug)->toBe('renter-explorer');
    expect(gateForGrace()->isInGracePeriod($user, PlanAudience::RENTER))->toBeFalse();
});

it('picks the most recently expired record when multiple fall in the grace window', function () {
    config()->set('subscription.grace_days', 7);
    $user = User::factory()->create();

    // Higher-tier grant, expired earlier.
    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('renter-premium'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(35),
        'expires_at' => now()->subDays(5),
    ]);

    // Lower-tier grant, expired more recently — wins.
    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('renter-explorer'),
        'source' => GrantSource::REFERRAL,
        'granted_at' => now()->subDays(31),
        'expires_at' => now()->subDay(),
    ]);

    expect(gateForGrace()->effectivePlan($user, PlanAudience::RENTER)?->slug)->toBe('renter-explorer');
});

it('respects a custom grace_days value from config', function () {
    config()->set('subscription.grace_days', 2);
    $user = User::factory()->create();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('renter-premium'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(31),
        'expires_at' => now()->subDays(3),
    ]);

    // 3 days expired with only 2 days grace → locked.
    expect(gateForGrace()->effectivePlan($user, PlanAudience::RENTER))->toBeNull();
});

it('does not include other-audience grants when computing grace', function () {
    config()->set('subscription.grace_days', 7);
    $user = User::factory()->create();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => planId('agent-premium'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(31),
        'expires_at' => now()->subDay(),
    ]);

    expect(gateForGrace()->isInGracePeriod($user, PlanAudience::RENTER))->toBeFalse();
    expect(gateForGrace()->isInGracePeriod($user, PlanAudience::AGENT))->toBeTrue();
});
