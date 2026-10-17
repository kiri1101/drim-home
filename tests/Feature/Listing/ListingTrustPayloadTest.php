<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\TrustScore;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

it('includes the agent trust score on each listing in the feed', function (): void {
    $agent = User::factory()->create();
    TrustScore::factory()->create(['user_id' => $agent->id, 'score' => 92]);
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
        'status' => MarketActivityStatus::ACTIVE,
    ]);

    $response = $this->getJson('/api/v1/listings');

    $response->assertOk()
        ->assertJsonPath('data.0.user.trust.score', '92.00');
});

it('returns a null trust score for an agent who has none yet', function (): void {
    $agent = User::factory()->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
        'status' => MarketActivityStatus::ACTIVE,
    ]);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    // assertJsonPath reads a missing key as null too, so pin that the key is
    // present: `trust: null` (no score yet) and no `trust` key at all (the
    // relation was never loaded) are different contracts.
    expect($response->json('data.0.user'))->toHaveKey('trust')
        ->and($response->json('data.0.user.trust'))->toBeNull();
});

/**
 * Seeds agents who each have a trust score and three live listings.
 */
function seedAgentsWithTrustedListings(int $count): void
{
    foreach (User::factory()->count($count)->create() as $agent) {
        TrustScore::factory()->create(['user_id' => $agent->id]);
        $property = Property::factory()->create(['owner_id' => $agent->id]);
        MarketActivity::factory()->count(3)->create([
            'user_id' => $agent->id,
            'property_id' => $property->id,
            'status' => MarketActivityStatus::ACTIVE,
        ]);
    }
}

/**
 * Runs the feed request and returns its query count and response.
 *
 * @return array{0: int, 1: TestResponse}
 */
function feedQueryCount(): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = test()->getJson('/api/v1/listings?per_page=50')->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    return [$queries, $response];
}

it('does not lazy-load a trust score per listing', function (): void {
    // Measures the uncached build: a cached feed would hide a missing eager load.
    config(['catalogue.cache.ttl' => 0]);

    seedAgentsWithTrustedListings(5);
    [$queriesForFive, $responseForFive] = feedQueryCount();

    seedAgentsWithTrustedListings(5);
    [$queriesForTen, $responseForTen] = feedQueryCount();

    // per_page=50 keeps both pages uncapped, so the second really holds twice
    // the rows and users; otherwise a page cap would hide a lazy load.
    expect($responseForFive->json('data'))->toHaveCount(15)
        ->and($responseForTen->json('data'))->toHaveCount(30);

    // A missing eager-load drops the key (whenLoaded), so check every value.
    expect($responseForFive->json('data.*.user.trust.score'))->toHaveCount(15)->each->not->toBeNull()
        ->and($responseForTen->json('data.*.user.trust.score'))->toHaveCount(30)->each->not->toBeNull();

    // Constant cost: doubling the agents must not add a single query.
    expect($queriesForTen)->toBe($queriesForFive);
});

it('includes the agent trust score on the listing detail', function (): void {
    $agent = User::factory()->create();
    TrustScore::factory()->create(['user_id' => $agent->id, 'score' => 88]);
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $this->getJson("/api/v1/listings/{$listing->uuid}")
        ->assertOk()
        ->assertJsonPath('data.user.trust.score', '88.00');
});

it('includes the agent trust score on the public agent profile listings', function (): void {
    $this->seed(RoleSeeder::class);
    $agent = User::factory()->withRole('agent')->identityVerified()->publishingEnabled()->create();
    TrustScore::factory()->create(['user_id' => $agent->id, 'score' => 77]);
    MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $this->getJson("/api/v1/agents/{$agent->uuid}/listings")
        ->assertOk()
        ->assertJsonPath('data.0.user.trust.score', '77.00');
});
