<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\MarketActivityStatus;
use App\Enums\PlanAudience;
use App\Models\MarketActivity;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Models\UserGrant;
use App\Services\Listing\ListingQuotaService;
use App\Services\Subscription\FeatureGateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function quotaAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

function publishAttempt(User $agent): TestResponse
{
    $listing = MarketActivity::factory()->draft()->withPhotos()->create(['user_id' => $agent->id]);

    return test()->actingAs($agent)->postJson("/api/v1/listings/{$listing->uuid}/publish");
}

function listingsFor(User $agent, int $count, string $state = 'active'): Collection
{
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    return MarketActivity::factory()->{$state}()->count($count)->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);
}

function grantPlan(User $agent, string $slug): void
{
    UserGrant::factory()->create([
        'user_id' => $agent->id,
        'plan_id' => Plan::query()->where('slug', $slug)->firstOrFail()->id,
        'source' => GrantSource::MANUAL,
        'expires_at' => now()->addDays(30),
    ]);
}

it('lets an agent with no plan publish up to the free allowance', function () {
    $agent = quotaAgent();
    listingsFor($agent, 1);

    publishAttempt($agent)->assertOk();
});

it('stops an agent at the free allowance', function () {
    $agent = quotaAgent();
    listingsFor($agent, 2);

    publishAttempt($agent)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_QUOTA_REACHED');
});

it('lets a paid agent publish without limit', function () {
    $agent = quotaAgent();
    grantPlan($agent, 'agent-pro');
    listingsFor($agent, 8);

    publishAttempt($agent)->assertOk();
});

it('counts only this agents live listings', function () {
    $agent = quotaAgent();
    listingsFor(quotaAgent(), 5);
    listingsFor($agent, 6, 'draft');
    listingsFor($agent, 6, 'archived');

    expect(app(ListingQuotaService::class)->activeListingCount($agent))->toBe(0);

    publishAttempt($agent)->assertOk();
});

it('does not limit drafting', function () {
    $agent = quotaAgent();
    listingsFor($agent, 5);
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
        'visit_fee' => 3000,
    ])->assertCreated();
});

it('keeps the lapsed allowance during grace, then drops to free', function () {
    $agent = quotaAgent();
    grantPlan($agent, 'agent-pro');

    $quota = app(ListingQuotaService::class);
    expect($quota->limitFor($agent))->toBe(-1);

    $this->travel(31)->days();
    app(FeatureGateService::class)->flush();
    expect($quota->limitFor($agent->fresh()))->toBe(-1);

    $this->travel(14)->days();
    app(FeatureGateService::class)->flush();
    expect($quota->limitFor($agent->fresh()))->toBe(2);
});

it('blocks new listings the moment the allowance shrinks, before any sweep runs', function () {
    $agent = quotaAgent();
    grantPlan($agent, 'agent-pro');
    $live = listingsFor($agent, 8);

    $this->travel(45)->days();
    app(FeatureGateService::class)->flush();

    publishAttempt($agent->fresh())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_QUOTA_REACHED');

    expect($live->every(fn (MarketActivity $l): bool => $l->fresh()->status === MarketActivityStatus::ACTIVE))
        ->toBeTrue();
});

it('reads the quota from the plan the agent actually holds', function () {
    $agent = quotaAgent();
    $quota = app(ListingQuotaService::class);

    expect($quota->limitFor($agent))->toBe(2);

    grantPlan($agent, 'agent-premium');
    app(FeatureGateService::class)->flush();

    expect($quota->limitFor($agent->fresh()))->toBe(-1)
        ->and(app(FeatureGateService::class)
            ->effectivePlan($agent->fresh(), PlanAudience::AGENT)?->slug)->toBe('agent-premium');
});
