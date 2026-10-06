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
        ->assertJsonPath('data.0.user.trust.score', 92);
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

it('loads trust scores without an N+1', function (): void {
    $agents = User::factory()->count(5)->create();

    foreach ($agents as $agent) {
        TrustScore::factory()->create(['user_id' => $agent->id]);
        $property = Property::factory()->create(['owner_id' => $agent->id]);
        MarketActivity::factory()->count(3)->create([
            'user_id' => $agent->id,
            'property_id' => $property->id,
            'status' => MarketActivityStatus::ACTIVE,
        ]);
    }

    DB::enableQueryLog();
    $this->getJson('/api/v1/listings')->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // One query per eager-loaded relation plus the page and its count — never
    // one per listing. Fifteen listings must not cost fifteen trust lookups.
    expect($queries)->toBeLessThan(15);
});

it('includes the agent trust score on the listing detail', function (): void {
    $agent = User::factory()->create();
    TrustScore::factory()->create(['user_id' => $agent->id, 'score' => 88]);
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $this->getJson("/api/v1/listings/{$listing->uuid}")
        ->assertOk()
        ->assertJsonPath('data.user.trust.score', 88);
});

it('includes the agent trust score on the public agent profile listings', function (): void {
    $this->seed(RoleSeeder::class);
    $agent = User::factory()->withRole('agent')->identityVerified()->publishingEnabled()->create();
    TrustScore::factory()->create(['user_id' => $agent->id, 'score' => 77]);
    MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $this->getJson("/api/v1/agents/{$agent->uuid}/listings")
        ->assertOk()
        ->assertJsonPath('data.0.user.trust.score', 77);
});
