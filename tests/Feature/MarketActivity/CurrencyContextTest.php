<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Currency;
use App\Models\MarketActivity;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('persists currency_id and country_id on the listing', function () {
    $agent = User::factory()->create();
    $agent->assignRole(UserRole::Agent->value);

    $listing = MarketActivity::factory()->create(['user_id' => $agent->id]);

    expect($listing->currency)->toBeInstanceOf(Currency::class)
        ->and($listing->currency->iso_code)->toBe('XAF')
        ->and($listing->country)->toBeInstanceOf(Country::class)
        ->and($listing->country->iso_code)->toBe('CM')
        ->and($listing->visit_fee)->toBe('3000.00');
});

it('exposes currency and country as objects in the resource', function () {
    $agent = User::factory()->create();
    $agent->assignRole(UserRole::Agent->value);
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
        'visit_fee' => 3000,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.currency.iso_code', 'XAF')
        ->assertJsonPath('data.currency.symbol', 'FCFA')
        ->assertJsonPath('data.currency.decimal_places', 0)
        ->assertJsonPath('data.country.iso_code', 'CM')
        ->assertJsonPath('data.country.name', 'Cameroon');
});

it('falls back to the agent profile country when country_iso_code is omitted', function () {
    $agent = User::factory()->create();
    $agent->assignRole(UserRole::Agent->value);
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
        'visit_fee' => 3000,
        // no country_iso_code or currency_iso_code — expect CM/XAF defaults
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.country.iso_code', 'CM')
        ->assertJsonPath('data.currency.iso_code', 'XAF');
});

it('rejects an inactive currency override', function () {
    $agent = User::factory()->create();
    $agent->assignRole(UserRole::Agent->value);
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson('/api/v1/listings', [
        'property_id' => $property->uuid,
        'type' => 'rent',
        'price' => 75000,
        'visit_fee' => 3000,
        'currency_iso_code' => 'USD', // seeded inactive
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('currency_iso_code');
});
