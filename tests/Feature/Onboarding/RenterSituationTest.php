<?php

declare(strict_types=1);

use App\Enums\RenterSituation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns null when user has no renter situation', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/onboarding/situation');

    $response->assertOk()
        ->assertJson(['data' => null]);
});

it('creates a renter situation for the authenticated user', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/onboarding/situation', [
        'situation' => RenterSituation::CurrentlyRenting->value,
        'current_city' => 'Douala',
        'current_neighborhood' => 'Makepe',
        'current_property_type' => 'apartment',
        'current_rent' => 75000,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.situation', 'currently_renting')
        ->assertJsonPath('data.current_city', 'Douala')
        ->assertJsonPath('data.current_neighborhood', 'Makepe');

    $this->assertDatabaseHas('renter_situations', [
        'user_id' => $user->id,
        'situation' => 'currently_renting',
        'current_city' => 'Douala',
    ]);
});

it('updates existing renter situation via POST (upsert)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/onboarding/situation', [
        'situation' => RenterSituation::CurrentlyRenting->value,
        'current_city' => 'Douala',
    ]);

    $response = $this->actingAs($user)->postJson('/api/v1/onboarding/situation', [
        'situation' => RenterSituation::FirstRental->value,
    ]);

    $response->assertOk()
        ->assertJsonPath('data.situation', 'first_rental');

    $this->assertDatabaseCount('renter_situations', 1);
});

it('updates renter situation via PUT', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/onboarding/situation', [
        'situation' => RenterSituation::CurrentlyRenting->value,
        'current_city' => 'Douala',
    ]);

    $response = $this->actingAs($user)->putJson('/api/v1/onboarding/situation', [
        'current_neighborhood' => 'Bonamoussadi',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.current_neighborhood', 'Bonamoussadi');
});

it('returns 404 when updating non-existent renter situation', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->putJson('/api/v1/onboarding/situation', [
        'current_city' => 'Douala',
    ]);

    $response->assertNotFound();
});

it('marks renter situation as completed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/onboarding/situation', [
        'situation' => RenterSituation::CurrentlyRenting->value,
    ]);

    $response = $this->actingAs($user)->postJson('/api/v1/onboarding/situation/complete');

    $response->assertOk();
    $this->assertNotNull($response->json('data.completed_at'));
});

it('validates situation field is required on create', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/onboarding/situation', [
        'current_city' => 'Douala',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['situation']);
});

it('validates situation field accepts only valid enum values', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/onboarding/situation', [
        'situation' => 'invalid_value',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['situation']);
});

it('requires authentication', function () {
    $response = $this->getJson('/api/v1/onboarding/situation');

    $response->assertUnauthorized();
});
