<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\PlanAudience;
use App\Enums\SubscriptionStatus;
use App\Http\Resources\V1\SubscriptionResource;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

function resourceArray(User $user, PlanAudience $audience): array
{
    return (new SubscriptionResource($user, $audience))->toArray(new Request);
}

it('emits null effective_plan + paid_plan when the user has never had a plan', function () {
    $user = User::factory()->create();

    $data = resourceArray($user, PlanAudience::RENTER);

    expect($data['effective_plan'])->toBeNull();
    expect($data['paid_plan'])->toBeNull();
    expect($data['effective_until'])->toBeNull();
    expect($data['grace_until'])->toBeNull();
    expect($data['is_in_grace_period'])->toBeFalse();
    expect($data['audience']['value'])->toBe('renter');
});

it('emits effective_plan from an active grant but leaves paid_plan null', function () {
    $user = User::factory()->create();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'renter-premium')->value('id'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now(),
        'expires_at' => now()->addDays(30),
    ]);

    $data = resourceArray($user, PlanAudience::RENTER);

    expect($data['effective_plan'])->not->toBeNull();
    expect($data['paid_plan'])->toBeNull();
    expect($data['is_in_grace_period'])->toBeFalse();
});

it('emits both effective_plan and paid_plan when a paid subscription is active', function () {
    $user = User::factory()->create();

    UserSubscription::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'renter-premium')->value('id'),
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now(),
        'ends_at' => now()->addDays(30),
    ]);

    $data = resourceArray($user, PlanAudience::RENTER);

    expect($data['effective_plan'])->not->toBeNull();
    expect($data['paid_plan'])->not->toBeNull();
    expect($data['is_in_grace_period'])->toBeFalse();
});

it('sets is_in_grace_period true with grace_until populated and paid_plan null after expiry', function () {
    config()->set('subscription.grace_days', 7);
    $user = User::factory()->create();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'renter-premium')->value('id'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(31),
        'expires_at' => now()->subDay(),
    ]);

    $data = resourceArray($user, PlanAudience::RENTER);

    expect($data['is_in_grace_period'])->toBeTrue();
    expect($data['grace_until'])->not->toBeNull();
    expect($data['effective_plan'])->not->toBeNull();
    expect($data['paid_plan'])->toBeNull();
    expect($data['effective_until'])->not->toBeNull();
});

it('uses grace_until as effective_until during grace', function () {
    config()->set('subscription.grace_days', 7);
    $user = User::factory()->create();

    $expiry = now()->subDay()->startOfSecond();
    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'renter-premium')->value('id'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now()->subDays(31),
        'expires_at' => $expiry,
    ]);

    $data = resourceArray($user, PlanAudience::RENTER);

    expect($data['effective_until']->toIso8601String())
        ->toBe($data['grace_until']->toIso8601String());
});

it('uses ends_at as effective_until during an active plan', function () {
    $user = User::factory()->create();

    $endsAt = now()->addDays(30)->startOfSecond();
    UserSubscription::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'renter-premium')->value('id'),
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now(),
        'ends_at' => $endsAt,
    ]);

    $data = resourceArray($user, PlanAudience::RENTER);

    expect($data['effective_until']->toIso8601String())->toBe($endsAt->toIso8601String());
    expect($data['grace_until'])->toBeNull();
});

it('scopes results to the requested audience', function () {
    $user = User::factory()->create();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'agent-premium')->value('id'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now(),
        'expires_at' => now()->addDays(30),
    ]);

    $renter = resourceArray($user, PlanAudience::RENTER);
    $agent = resourceArray($user, PlanAudience::AGENT);

    expect($renter['effective_plan'])->toBeNull();
    expect($agent['effective_plan'])->not->toBeNull();
});
