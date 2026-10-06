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

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonPath('data.0.user.trust', null);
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
    $response = test()->getJson('/api/v1/listings')->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    return [$queries, $response];
}

it('does not lazy-load a trust score per listing', function (): void {
    seedAgentsWithTrustedListings(5);
    [$queriesForFive, $response] = feedQueryCount();

    // A missing eager-load drops the key (whenLoaded), so check every value.
    expect($response->json('data.*.user.trust.score'))->toHaveCount(15)->each->not->toBeNull();

    seedAgentsWithTrustedListings(5);
    [$queriesForTen] = feedQueryCount();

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
