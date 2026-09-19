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

// ---- #141: My plan sells nothing the code does not enforce --------------------

it('carries enforced entitlements, not every seeded feature', function () {
    /*
     * The same problem as #130, one screen along. Agent Pro is seeded with
     * listing_analytics, lead_management, a response-time badge and zone
     * coverage; none of them gate anything, so a My plan screen built from this
     * payload would list four features the product does not have.
     */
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
    // description is English-only seeder text; the client renders its own,
    // translated, from the entitlements (#132).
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
