<?php

declare(strict_types=1);

use App\Enums\SearchUrgency;
use App\Models\SearchPreference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists search preferences for authenticated user', function () {
    $user = User::factory()->create();
    SearchPreference::factory()->count(3)->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/api/v1/onboarding/search-preferences');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('does not list other users search preferences', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    SearchPreference::factory()->count(2)->create(['user_id' => $other->id]);

    $response = $this->actingAs($user)->getJson('/api/v1/onboarding/search-preferences');

    $response->assertOk()
        ->assertJsonCount(0, 'data');
});

it('creates a search preference', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/onboarding/search-preferences', [
        'min_price' => 30000,
        'max_price' => 80000,
        'min_rooms' => 2,
        'urgency' => SearchUrgency::Urgent->value,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.min_rooms', 2)
        ->assertJsonPath('data.urgency', 'urgent');

    $this->assertDatabaseHas('search_preferences', [
        'user_id' => $user->id,
        'min_rooms' => 2,
    ]);
});

it('shows a specific search preference', function () {
    $user = User::factory()->create();
    $preference = SearchPreference::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson("/api/v1/onboarding/search-preferences/{$preference->uuid}");

    $response->assertOk()
        ->assertJsonPath('data.id', $preference->uuid);
});

it('forbids viewing another users search preference', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $preference = SearchPreference::factory()->create(['user_id' => $other->id]);

    $response = $this->actingAs($user)->getJson("/api/v1/onboarding/search-preferences/{$preference->uuid}");

    $response->assertForbidden();
});

it('updates a search preference', function () {
    $user = User::factory()->create();
    $preference = SearchPreference::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->putJson("/api/v1/onboarding/search-preferences/{$preference->uuid}", [
        'min_rooms' => 4,
        'is_active' => false,
    ]);

    $response->assertOk()
        ->assertJsonPath('data.min_rooms', 4)
        ->assertJsonPath('data.is_active', false);
});

it('forbids updating another users search preference', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $preference = SearchPreference::factory()->create(['user_id' => $other->id]);

    $response = $this->actingAs($user)->putJson("/api/v1/onboarding/search-preferences/{$preference->uuid}", [
        'min_rooms' => 4,
    ]);

    $response->assertForbidden();
});

it('deletes a search preference', function () {
    $user = User::factory()->create();
    $preference = SearchPreference::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->deleteJson("/api/v1/onboarding/search-preferences/{$preference->uuid}");

    $response->assertNoContent();
    $this->assertSoftDeleted('search_preferences', ['id' => $preference->id]);
});

it('forbids deleting another users search preference', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $preference = SearchPreference::factory()->create(['user_id' => $other->id]);

    $response = $this->actingAs($user)->deleteJson("/api/v1/onboarding/search-preferences/{$preference->uuid}");

    $response->assertForbidden();
});

it('validates max_price must be greater than or equal to min_price', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/onboarding/search-preferences', [
        'min_price' => 100000,
        'max_price' => 50000,
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['max_price']);
});

it('requires authentication', function () {
    $response = $this->getJson('/api/v1/onboarding/search-preferences');

    $response->assertUnauthorized();
});
