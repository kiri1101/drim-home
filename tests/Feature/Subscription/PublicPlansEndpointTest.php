<?php

declare(strict_types=1);

use App\Models\Feature;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('lists the plans on sale to a guest, grouped by audience in tier order', function () {
    Plan::factory()->forAgents(7)->create(['slug' => 'agent-late']);

    $this->getJson('/api/v1/plans')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.slug', 'agent-free')
        ->assertJsonPath('data.1.slug', 'agent-pro')
        ->assertJsonPath('data.2.slug', 'agent-late')
        ->assertJsonPath('data.3.slug', 'renter-free');
});

it('describes a plan with its price, currency, period and enforced entitlements', function () {
    $pro = Plan::query()->where('slug', 'agent-pro')->firstOrFail();

    $plan = collect($this->getJson('/api/v1/plans')->assertOk()->json('data'))->firstWhere('slug', 'agent-pro');

    expect($plan)->toBe([
        'id' => $pro->uuid,
        'slug' => 'agent-pro',
        'name' => 'Agent Pro',
        'audience' => ['value' => 'agent', 'label' => 'Agent'],
        'tier_rank' => 1,
        'price' => '5000.00',
        'currency' => ['iso_code' => 'XAF', 'symbol' => 'FCFA', 'decimal_places' => 0],
        'billing_period' => ['value' => 'monthly', 'label' => 'Monthly'],
        'entitlements' => ['max_active_listings' => -1],
    ]);
});

it('leaves out seeded features that no code enforces', function () {
    $pro = collect($this->getJson('/api/v1/plans')->json('data'))->firstWhere('slug', 'agent-pro');

    expect(array_keys($pro['entitlements']))->toBe(['max_active_listings']);
});

it('reflects an allowance an admin changed', function () {
    $free = Plan::query()->where('slug', 'agent-free')->firstOrFail();
    $feature = Feature::query()->where('slug', 'max_active_listings')->firstOrFail();
    $free->features()->updateExistingPivot($feature->id, ['value' => json_encode(5)]);

    $this->getJson('/api/v1/plans')
        ->assertJsonPath('data.0.slug', 'agent-free')
        ->assertJsonPath('data.0.entitlements.max_active_listings', 5);
});

it('returns entitlements as a JSON object even when a plan has none', function () {
    $body = $this->getJson('/api/v1/plans?audience=renter')->assertOk()->getContent();

    expect($body)->toContain('"entitlements":{}');
});

it('filters by audience', function () {
    $this->getJson('/api/v1/plans?audience=agent')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.slug', 'agent-free')
        ->assertJsonPath('data.1.slug', 'agent-pro');
});

it('rejects an unknown audience', function () {
    $this->getJson('/api/v1/plans?audience=landlord')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('audience');
});

it('returns an id the subscribe endpoint accepts', function () {
    Http::fake([
        '*/payment' => Http::response([
            'code' => '201',
            'data' => ['payment_url' => 'https://checkout.cinetpay.com/abc', 'payment_token' => 'TOKEN-XYZ'],
        ], 200),
    ]);

    $proId = collect($this->getJson('/api/v1/plans')->json('data'))->firstWhere('slug', 'agent-pro')['id'];

    $this->actingAs(User::factory()->create())
        ->postJson("/api/v1/subscriptions/{$proId}/subscribe")
        ->assertStatus(202);
});
