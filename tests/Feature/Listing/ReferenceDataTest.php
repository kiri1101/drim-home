<?php

declare(strict_types=1);

use App\Models\Amenity;
use App\Models\AmenityCategory;
use App\Models\Location;
use App\Models\PropertyType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// --- Property Types ---

it('lists property types publicly', function () {
    PropertyType::factory()->count(3)->create();

    $response = $this->getJson('/api/v1/property-types');

    $response->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data' => [['id', 'name', 'description']]]);
});

// --- Amenities ---

it('lists amenity categories with amenities', function () {
    $category = AmenityCategory::factory()->create();
    Amenity::factory()->count(3)->create(['amenity_category_id' => $category->id]);

    $response = $this->getJson('/api/v1/amenities');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonCount(3, 'data.0.amenities');
});

it('excludes inactive categories and amenities', function () {
    $activeCategory = AmenityCategory::factory()->create(['is_active' => true]);
    $inactiveCategory = AmenityCategory::factory()->create(['is_active' => false]);
    Amenity::factory()->create(['amenity_category_id' => $activeCategory->id, 'is_active' => true]);
    Amenity::factory()->create(['amenity_category_id' => $activeCategory->id, 'is_active' => false]);

    $response = $this->getJson('/api/v1/amenities');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonCount(1, 'data.0.amenities');
});

// --- Locations ---

it('lists root locations', function () {
    $country = Location::factory()->country()->create();
    Location::factory()->city($country)->create();

    $response = $this->getJson('/api/v1/locations');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.type', 'country');
});

it('lists locations by type', function () {
    Location::factory()->country()->create();
    Location::factory()->city()->count(3)->create();

    $response = $this->getJson('/api/v1/locations?type=city');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('lists child locations by parent', function () {
    $city = Location::factory()->city()->create();
    Location::factory()->neighborhood($city)->count(4)->create();
    Location::factory()->neighborhood()->count(2)->create();

    $response = $this->getJson("/api/v1/locations?parent_id={$city->uuid}");

    $response->assertOk()
        ->assertJsonCount(4, 'data');
});

it('shows a location with children', function () {
    $city = Location::factory()->city()->create();
    Location::factory()->neighborhood($city)->count(3)->create();

    $response = $this->getJson("/api/v1/locations/{$city->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.id', $city->uuid)
        ->assertJsonCount(3, 'data.children');
});
