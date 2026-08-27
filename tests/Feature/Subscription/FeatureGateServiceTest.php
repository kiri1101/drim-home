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

function gate(): FeatureGateService
{
    return app(FeatureGateService::class);
}

function subscribeTo(User $user, string $planSlug): UserSubscription
{
    $plan = Plan::query()->where('slug', $planSlug)->firstOrFail();

    return UserSubscription::factory()->create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now(),
        'ends_at' => now()->addDays(30),
    ]);
}

function grantTo(User $user, string $planSlug, GrantSource $source = GrantSource::SIGNUP, int $days = 30): UserGrant
{
    $plan = Plan::query()->where('slug', $planSlug)->firstOrFail();

    return UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'source' => $source,
        'granted_at' => now(),
        'expires_at' => now()->addDays($days),
    ]);
}

it('returns null effective plan for users with no active subscription', function () {
    $user = User::factory()->create();

    expect(gate()->effectivePlan($user, PlanAudience::AGENT))->toBeNull();
    expect(gate()->effectivePlan($user, PlanAudience::RENTER))->toBeNull();
});

it('returns the subscribed plan when one is active', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'agent-pro');

    $plan = gate()->effectivePlan($user, PlanAudience::AGENT);

    expect($plan?->slug)->toBe('agent-pro');
});

it('returns null for an audience the user has not subscribed to', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'agent-pro');

    expect(gate()->effectivePlan($user, PlanAudience::RENTER))->toBeNull();
});

it('picks the highest tier_rank when multiple active subscriptions exist', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'agent-pro');
    subscribeTo($user, 'agent-premium');

    expect(gate()->effectivePlan($user, PlanAudience::AGENT)?->slug)->toBe('agent-premium');
});

it('ignores expired subscriptions when resolving the plan', function () {
    $user = User::factory()->create();
    UserSubscription::factory()->expired()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'agent-premium')->value('id'),
    ]);

    expect(gate()->effectivePlan($user, PlanAudience::AGENT))->toBeNull();
});

it('ignores cancelled subscriptions when resolving the plan', function () {
    $user = User::factory()->create();
    UserSubscription::factory()->cancelled()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'agent-premium')->value('id'),
    ]);

    expect(gate()->effectivePlan($user, PlanAudience::AGENT))->toBeNull();
});

it('returns true for can() when the plan unlocks a bool feature', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'agent-pro');

    expect(gate()->can($user, PlanAudience::AGENT, 'listing_analytics'))->toBeTrue();
});

it('returns false for can() when the user has no plan', function () {
    $user = User::factory()->create();

    expect(gate()->can($user, PlanAudience::AGENT, 'listing_analytics'))->toBeFalse();
});

it('returns false for can() when the plan does not unlock the feature', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'agent-pro');

    expect(gate()->can($user, PlanAudience::AGENT, 'featured_placement'))->toBeFalse();
});

it('returns the int limit when the plan declares one', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'agent-free');

    expect(gate()->limit($user, PlanAudience::AGENT, 'max_active_listings'))->toBe(2);
});

it('returns -1 (unlimited sentinel) on the premium tier', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'agent-premium');

    expect(gate()->limit($user, PlanAudience::AGENT, 'max_active_listings'))->toBe(-1);
});

it('returns 0 limit when the user has no plan at all', function () {
    $user = User::factory()->create();

    expect(gate()->limit($user, PlanAudience::AGENT, 'max_active_listings'))->toBe(0);
});

it('memoizes plan lookups within a single request', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'renter-explorer');

    $svc = gate();
    $svc->effectivePlan($user, PlanAudience::RENTER);

    UserSubscription::query()->where('user_id', $user->id)->delete();

    expect($svc->effectivePlan($user, PlanAudience::RENTER)?->slug)
        ->toBe('renter-explorer');
});

it('the for() fluent wrapper resolves the audience automatically', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'renter-premium');

    expect(gate()->for($user)->can('heatmaps'))->toBeTrue();
    expect(gate()->for($user)->can('ai_alerts'))->toBeTrue();
    expect(gate()->for($user)->can('featured_placement'))->toBeFalse();
});

it('User::activePlan delegates to the gate service', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'agent-premium');

    expect($user->activePlan(PlanAudience::AGENT)?->slug)->toBe('agent-premium');
});

it('returns the granted plan when the user has only a grant (no subscription)', function () {
    $user = User::factory()->create();
    grantTo($user, 'renter-premium');

    expect(gate()->effectivePlan($user, PlanAudience::RENTER)?->slug)->toBe('renter-premium');
});

it('picks the higher tier when a grant and a subscription both exist', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'renter-explorer'); // tier 1
    grantTo($user, 'renter-premium');      // tier 2 — wins

    expect(gate()->effectivePlan($user, PlanAudience::RENTER)?->slug)->toBe('renter-premium');
});

it('keeps the higher-tier paid plan when the grant is for a lower tier', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'renter-premium');  // tier 2 — wins
    grantTo($user, 'renter-explorer');     // tier 1

    expect(gate()->effectivePlan($user, PlanAudience::RENTER)?->slug)->toBe('renter-premium');
});

it('ignores expired grants', function () {
    $user = User::factory()->create();
    UserGrant::factory()->expired()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'renter-premium')->value('id'),
    ]);

    expect(gate()->effectivePlan($user, PlanAudience::RENTER))->toBeNull();
});

it('flush() clears the memoization cache', function () {
    $user = User::factory()->create();
    subscribeTo($user, 'renter-explorer');

    $svc = gate();
    $svc->effectivePlan($user, PlanAudience::RENTER);
    $svc->flush();

    UserSubscription::query()->where('user_id', $user->id)->delete();

    expect($svc->effectivePlan($user, PlanAudience::RENTER))->toBeNull();
});
