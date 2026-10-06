<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns an empty, coherent page when no listing matches', function (): void {
    $agent = User::factory()->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
        'status' => MarketActivityStatus::ACTIVE,
        'price' => 1000,
    ]);

    $response = $this->getJson('/api/v1/listings?min_price=999999999')->assertOk();

    expect($response->json('data'))->toBe([])
        ->and($response->json('meta.total'))->toBe(0)
        ->and($response->json('meta.current_page'))->toBe(1)
        ->and($response->json('meta.last_page'))->toBe(1);
});

it('matches only properties carrying every requested amenity', function (): void {
    $agent = User::factory()->create();
    $amenities = Amenity::factory()->count(3)->create();

    $hasTwo = Property::factory()->create(['owner_id' => $agent->id]);
    $hasTwo->amenities()->attach($amenities->take(2)->pluck('id'));
    MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => $hasTwo->id,
        'status' => MarketActivityStatus::ACTIVE,
    ]);

    $response = $this->getJson("/api/v1/listings?amenity_ids[]={$amenities[0]->uuid}&amenity_ids[]={$amenities[1]->uuid}&amenity_ids[]={$amenities[2]->uuid}")
        ->assertOk();

    // The property has two of the three requested amenities, so it must not
    // match. A count-constrained whereHas that compares wrongly returns every
    // property with *any* of them.
    expect($response->json('data'))->toBe([]);
});

it('combines property filters without losing any of them', function (): void {
    $agent = User::factory()->create();
    $location = Location::factory()->create();
    $otherLocation = Location::factory()->create();

    $wanted = Property::factory()->create([
        'owner_id' => $agent->id,
        'location_id' => $location->id,
        'bedrooms' => 2,
        'is_furnished' => true,
    ]);
    $others = [
        Property::factory()->create(['owner_id' => $agent->id, 'location_id' => $location->id, 'bedrooms' => 5, 'is_furnished' => true]),
        Property::factory()->create(['owner_id' => $agent->id, 'location_id' => $location->id, 'bedrooms' => 0, 'is_furnished' => true]),
        Property::factory()->create(['owner_id' => $agent->id, 'location_id' => $otherLocation->id, 'bedrooms' => 2, 'is_furnished' => true]),
        Property::factory()->create(['owner_id' => $agent->id, 'location_id' => $location->id, 'bedrooms' => 2, 'is_furnished' => false]),
    ];

    foreach ([$wanted, ...$others] as $property) {
        MarketActivity::factory()->create([
            'user_id' => $agent->id,
            'property_id' => $property->id,
            'status' => MarketActivityStatus::ACTIVE,
        ]);
    }

    $response = $this->getJson("/api/v1/listings?location_id={$location->uuid}&min_bedrooms=1&max_bedrooms=3&is_furnished=1")
        ->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.property.bedrooms'))->toBe(2);
});

it('keeps is_furnished=0 as a real filter value', function (): void {
    $agent = User::factory()->create();
    $furnished = Property::factory()->create(['owner_id' => $agent->id, 'is_furnished' => true]);
    $unfurnished = Property::factory()->create(['owner_id' => $agent->id, 'is_furnished' => false]);

    foreach ([$furnished, $unfurnished] as $property) {
        MarketActivity::factory()->create([
            'user_id' => $agent->id,
            'property_id' => $property->id,
            'status' => MarketActivityStatus::ACTIVE,
        ]);
    }

    $response = $this->getJson('/api/v1/listings?is_furnished=0')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.property.is_furnished'))->toBeFalse();
});

it('breaks ties in the chosen sort by id, in the same direction', function (): void {
    $agent = User::factory()->create();
    $listings = collect(range(1, 3))->map(fn (): MarketActivity => MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => Property::factory()->create(['owner_id' => $agent->id])->id,
        'status' => MarketActivityStatus::ACTIVE,
        'price' => 100000,
        'available_from' => '2026-11-01',
    ]));

    // Descending on purpose: with no tiebreaker the tied rows come back in
    // physical (insertion) order, which a descending id order contradicts.
    $byPrice = $this->getJson('/api/v1/listings?sort_by=price&sort_direction=desc')->assertOk();
    $byDate = $this->getJson('/api/v1/listings?sort_by=available_from&sort_direction=desc')->assertOk();

    $expected = $listings->reverse()->pluck('uuid')->values()->all();

    expect(collect($byPrice->json('data'))->pluck('id')->all())->toBe($expected)
        ->and(collect($byDate->json('data'))->pluck('id')->all())->toBe($expected);
});

it('breaks created_at ties by id on the public agent profile listings', function (): void {
    $this->seed(RoleSeeder::class);
    $agent = User::factory()->withRole('agent')->identityVerified()->publishingEnabled()->create();
    $listings = collect(range(1, 3))->map(fn (): MarketActivity => MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => Property::factory()->create(['owner_id' => $agent->id])->id,
        'status' => MarketActivityStatus::ACTIVE,
        'created_at' => '2026-10-01 09:00:00',
    ]));

    $response = $this->getJson("/api/v1/agents/{$agent->uuid}/listings")->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())
        ->toBe($listings->reverse()->pluck('uuid')->values()->all());
});

it('keeps zero bedroom bounds as a real filter value', function (): void {
    $agent = User::factory()->create();
    $studio = Property::factory()->create(['owner_id' => $agent->id, 'bedrooms' => 0]);
    $twoBed = Property::factory()->create(['owner_id' => $agent->id, 'bedrooms' => 2]);

    foreach ([$studio, $twoBed] as $property) {
        MarketActivity::factory()->create([
            'user_id' => $agent->id,
            'property_id' => $property->id,
            'status' => MarketActivityStatus::ACTIVE,
        ]);
    }

    $response = $this->getJson('/api/v1/listings?min_bedrooms=0&max_bedrooms=0')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.property.bedrooms'))->toBe(0);
});
