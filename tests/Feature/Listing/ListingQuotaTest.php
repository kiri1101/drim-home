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
    $listing = MarketActivity::factory()->draft()->create(['user_id' => $agent->id]);

    return test()->actingAs($agent)->postJson("/api/v1/listings/{$listing->uuid}/publish");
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

// --- The free floor ---

it('lets an agent with no plan publish up to the free allowance', function () {
    // agent-free is seeded with max_active_listings = 5. Without a floor, an agent
    // who never pays resolves to no plan at all and could publish nothing, while
    // the free tier sat in the database advertising five.
    $agent = quotaAgent();
    MarketActivity::factory()->active()->count(4)->create(['user_id' => $agent->id]);

    publishAttempt($agent)->assertOk();
});

it('stops an agent at the free allowance', function () {
    $agent = quotaAgent();
    MarketActivity::factory()->active()->count(5)->create(['user_id' => $agent->id]);

    publishAttempt($agent)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_QUOTA_REACHED');
});

// --- Paid tiers ---

it('lets a paid agent publish without limit', function () {
    // agent-pro and agent-premium are seeded with the -1 unlimited sentinel.
    $agent = quotaAgent();
    grantPlan($agent, 'agent-pro');
    MarketActivity::factory()->active()->count(50)->create(['user_id' => $agent->id]);

    publishAttempt($agent)->assertOk();
});

// --- What counts ---

it('counts only this agents live listings', function () {
    $agent = quotaAgent();
    MarketActivity::factory()->active()->count(5)->create(); // someone else's
    MarketActivity::factory()->draft()->count(10)->create(['user_id' => $agent->id]);
    MarketActivity::factory()->archived()->count(10)->create(['user_id' => $agent->id]);

    expect(app(ListingQuotaService::class)->activeListingCount($agent))->toBe(0);

    publishAttempt($agent)->assertOk();
});

it('does not limit drafting', function () {
    // The quota is on what renters can see, not on what an agent may prepare.
    $agent = quotaAgent();
    MarketActivity::factory()->active()->count(5)->create(['user_id' => $agent->id]);
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
        'visit_fee' => 3000,
    ])->assertCreated();
});

// --- Grace ---

it('keeps the lapsed allowance during grace, then drops to free', function () {
    $agent = quotaAgent();
    grantPlan($agent, 'agent-pro');

    $quota = app(ListingQuotaService::class);
    expect($quota->limitFor($agent))->toBe(-1);

    // Day 31: expired, inside the 7-day grace window — still unlimited.
    $this->travel(31)->days();
    app(FeatureGateService::class)->flush();
    expect($quota->limitFor($agent->fresh()))->toBe(-1);

    // Day 45: grace closed. Falls to the free allowance rather than to zero.
    $this->travel(14)->days();
    app(FeatureGateService::class)->flush();
    expect($quota->limitFor($agent->fresh()))->toBe(5);
});

it('leaves listings live when the allowance shrinks, but blocks new ones', function () {
    // Nothing is retroactively unpublished — an agent dropping to free keeps what
    // is already visible and simply cannot add to it until back under the limit.
    $agent = quotaAgent();
    grantPlan($agent, 'agent-pro');
    $live = MarketActivity::factory()->active()->count(8)->create(['user_id' => $agent->id]);

    $this->travel(45)->days();
    app(FeatureGateService::class)->flush();

    publishAttempt($agent->fresh())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_QUOTA_REACHED');

    expect($live->every(fn (MarketActivity $l): bool => $l->fresh()->status === MarketActivityStatus::ACTIVE))
        ->toBeTrue();
});

// --- The resolver itself ---

it('reads the quota from the plan the agent actually holds', function () {
    $agent = quotaAgent();
    $quota = app(ListingQuotaService::class);

    expect($quota->limitFor($agent))->toBe(5);

    grantPlan($agent, 'agent-premium');
    app(FeatureGateService::class)->flush();

    expect($quota->limitFor($agent->fresh()))->toBe(-1)
        ->and(app(FeatureGateService::class)
            ->effectivePlan($agent->fresh(), PlanAudience::AGENT)?->slug)->toBe('agent-premium');
});
