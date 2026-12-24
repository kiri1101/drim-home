<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('rejects unauthenticated callers', function () {
    $this->getJson('/api/v1/subscriptions/current?audience=renter')
        ->assertUnauthorized();
});

it('requires an audience query parameter', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/subscriptions/current')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['audience']);
});

it('rejects an invalid audience value', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/subscriptions/current?audience=ghost')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['audience']);
});

it('returns the subscription state for the authenticated user', function () {
    $user = User::factory()->create();

    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'renter-premium')->value('id'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now(),
        'expires_at' => now()->addDays(30),
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/v1/subscriptions/current?audience=renter')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'audience' => ['value', 'label'],
                'effective_plan',
                'effective_until',
                'is_in_grace_period',
                'grace_until',
                'paid_plan',
            ],
        ]);

    $response->assertJsonPath('data.audience.value', 'renter');
    $response->assertJsonPath('data.is_in_grace_period', false);
    $response->assertJsonPath('data.effective_plan.slug', 'renter-premium');
});

it('carries enforced entitlements, not every seeded feature', function () {
    $user = User::factory()->create();
    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'agent-pro')->value('id'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now(),
        'expires_at' => now()->addDays(30),
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/v1/subscriptions/current?audience=agent')
        ->assertOk()
        ->assertJsonPath('data.effective_plan.slug', 'agent-pro')
        ->assertJsonPath('data.effective_plan.entitlements.max_active_listings', -1);

    expect(array_keys($response->json('data.effective_plan.entitlements')))->toBe(['max_active_listings'])
        ->and($response->getContent())->not->toContain('listing_analytics')
        ->and($response->getContent())->not->toContain('lead_management');
});

it('leaves the seeded sales copy out of the plan payload', function () {
    $user = User::factory()->create();
    UserGrant::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'agent-pro')->value('id'),
        'source' => GrantSource::SIGNUP,
        'granted_at' => now(),
        'expires_at' => now()->addDays(30),
    ]);

    $plan = $this->actingAs($user)
        ->getJson('/api/v1/subscriptions/current?audience=agent')
        ->assertOk()
        ->json('data.effective_plan');

    expect($plan)->not->toHaveKey('description')
        ->and($plan)->not->toHaveKey('features')
        ->and(array_keys($plan))
        ->toBe(['id', 'slug', 'name', 'audience', 'tier_rank', 'price', 'currency', 'billing_period', 'entitlements']);
});

it('returns null effective_plan when the user has no plan in that audience', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/subscriptions/current?audience=agent')
        ->assertOk()
        ->assertJsonPath('data.effective_plan', null)
        ->assertJsonPath('data.paid_plan', null)
        ->assertJsonPath('data.is_in_grace_period', false);
});
