<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function agent(): User
{
    $agent = User::factory()->create();
    $agent->assignRole(UserRole::Agent->value);

    return $agent;
}

it('rejects a listing with a visit fee below the XAF minimum', function () {
    $agent = agent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
        'visit_fee' => 500, // XAF min is 1000
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('visit_fee');
});

it('rejects a listing with a visit fee above the XAF maximum', function () {
    $agent = agent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
        'visit_fee' => 12000, // XAF max is 10000
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('visit_fee');
});

it('accepts a listing with a visit fee at the platform default (3000 XAF)', function () {
    $agent = agent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
        'visit_fee' => 3000,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.visit_fee', '3000.00');
});

it('rejects a listing with no visit fee at all (required)', function () {
    $agent = agent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('visit_fee');
});
