<?php

declare(strict_types=1);

use App\Models\Amenity;
use App\Models\AmenityCategory;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function createAgent(): User
{
    return User::factory()->withRole('agent')->create();
}

function createRenter(): User
{
    return User::factory()->withRole('renter')->create();
}

it('lists properties for authenticated agent', function () {
    $agent = createAgent();
    Property::factory()->count(3)->create(['owner_id' => $agent->id]);
    Property::factory()->count(2)->create();

    $response = $this->actingAs($agent)->getJson('/api/v1/properties');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('requires agent role to access properties', function () {
    $renter = createRenter();

    $response = $this->actingAs($renter)->getJson('/api/v1/properties');

    $response->assertForbidden();
});

it('requires authentication to access properties', function () {
    $response = $this->getJson('/api/v1/properties');

    $response->assertUnauthorized();
});

it('creates a property', function () {
    $agent = createAgent();
    $location = Location::factory()->create();
    $propertyType = PropertyType::factory()->create();

    $response = $this->actingAs($agent)->postJson('/api/v1/properties', [
        'location_id' => $location->uuid,
        'property_type_id' => $propertyType->uuid,
        'title' => 'Beautiful apartment in Makepe',
        'description' => 'A well-maintained 2-bedroom apartment.',
        'bedrooms' => 2,
        'bathrooms' => 1,
        'toilets' => 1,
        'size' => 65.50,
        'is_furnished' => true,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.title', 'Beautiful apartment in Makepe')
        ->assertJsonPath('data.bedrooms', 2)
        ->assertJsonPath('data.is_furnished', true)
        ->assertJsonPath('data.property_type.id', $propertyType->uuid)
        ->assertJsonPath('data.location.id', $location->uuid);

    $this->assertDatabaseHas('properties', [
        'owner_id' => $agent->id,
        'title' => 'Beautiful apartment in Makepe',
    ]);
});

it('creates a property with amenities', function () {
    $agent = createAgent();
    $location = Location::factory()->create();
    $propertyType = PropertyType::factory()->create();
    $category = AmenityCategory::factory()->create();
    $amenities = Amenity::factory()->count(3)->create(['amenity_category_id' => $category->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/properties', [
        'location_id' => $location->uuid,
        'property_type_id' => $propertyType->uuid,
        'title' => 'Furnished Studio',
        'amenity_ids' => $amenities->pluck('uuid')->toArray(),
    ]);

    $response->assertCreated()
        ->assertJsonCount(3, 'data.amenities');
});

it('validates required fields on property creation', function () {
    $agent = createAgent();

    $response = $this->actingAs($agent)->postJson('/api/v1/properties', []);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['location_id', 'property_type_id', 'title']);
});

it('shows a property', function () {
    $agent = createAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->getJson("/api/v1/properties/{$property->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.id', $property->uuid);
});

it('forbids viewing another agents property', function () {
    $agent = createAgent();
    $other = createAgent();
    $property = Property::factory()->create(['owner_id' => $other->id]);

    $response = $this->actingAs($agent)->getJson("/api/v1/properties/{$property->uuid}");

    $response->assertForbidden();
});

it('updates a property', function () {
    $agent = createAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->putJson("/api/v1/properties/{$property->uuid}", [
        'title' => 'Updated Title',
        'bedrooms' => 4,
    ]);

    $response->assertOk()
        ->assertJsonPath('data.title', 'Updated Title')
        ->assertJsonPath('data.bedrooms', 4);
});

it('updates property amenities', function () {
    $agent = createAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $category = AmenityCategory::factory()->create();
    $amenities = Amenity::factory()->count(2)->create(['amenity_category_id' => $category->id]);
    $property->amenities()->sync($amenities->pluck('id'));

    $newAmenity = Amenity::factory()->create(['amenity_category_id' => $category->id]);

    $response = $this->actingAs($agent)->putJson("/api/v1/properties/{$property->uuid}", [
        'amenity_ids' => [$newAmenity->uuid],
    ]);

    $response->assertOk()
        ->assertJsonCount(1, 'data.amenities');
});

it('forbids updating another agents property', function () {
    $agent = createAgent();
    $other = createAgent();
    $property = Property::factory()->create(['owner_id' => $other->id]);

    $response = $this->actingAs($agent)->putJson("/api/v1/properties/{$property->uuid}", [
        'title' => 'Hack',
    ]);

    $response->assertForbidden();
});

it('deletes a property', function () {
    $agent = createAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->deleteJson("/api/v1/properties/{$property->uuid}");

    $response->assertNoContent();
    $this->assertSoftDeleted('properties', ['id' => $property->id]);
});

it('deletes the draft and archived listings of a deleted property', function () {
    $agent = createAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $listings = collect(['draft', 'archived'])->map(fn (string $status) => MarketActivity::factory()->create(['property_id' => $property->id, 'user_id' => $agent->id, 'status' => $status]));
    $other = MarketActivity::factory()->create(['user_id' => $agent->id, 'status' => 'draft']);

    $this->actingAs($agent)->deleteJson("/api/v1/properties/{$property->uuid}")->assertNoContent();

    expect(MarketActivity::pluck('id')->all())->toBe([$other->id])
        ->and($listings)->toHaveCount(2);
});

it('forbids deleting another agents property', function () {
    $agent = createAgent();
    $other = createAgent();
    $property = Property::factory()->create(['owner_id' => $other->id]);

    $response = $this->actingAs($agent)->deleteJson("/api/v1/properties/{$property->uuid}");

    $response->assertForbidden();
});
