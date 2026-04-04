<?php

declare(strict_types=1);

use App\Models\MarketActivity;
use App\Models\SavedListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists saved listings for authenticated user', function () {
    $user = User::factory()->create();
    $listings = MarketActivity::factory()->active()->count(3)->create();

    foreach ($listings as $listing) {
        SavedListing::factory()->create([
            'user_id' => $user->id,
            'market_activity_id' => $listing->id,
        ]);
    }

    $response = $this->actingAs($user)->getJson('/api/v1/saved-listings');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('saves a listing', function () {
    $user = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create();

    $response = $this->actingAs($user)->postJson("/api/v1/saved-listings/{$listing->uuid}");

    $response->assertCreated();

    $this->assertDatabaseHas('saved_listings', [
        'user_id' => $user->id,
        'market_activity_id' => $listing->id,
    ]);
});

it('does not duplicate saved listings', function () {
    $user = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create();

    $this->actingAs($user)->postJson("/api/v1/saved-listings/{$listing->uuid}");
    $this->actingAs($user)->postJson("/api/v1/saved-listings/{$listing->uuid}");

    expect(SavedListing::where('user_id', $user->id)->count())->toBe(1);
});

it('unsaves a listing', function () {
    $user = User::factory()->create();
    $listing = MarketActivity::factory()->active()->create();
    SavedListing::factory()->create([
        'user_id' => $user->id,
        'market_activity_id' => $listing->id,
    ]);

    $response = $this->actingAs($user)->deleteJson("/api/v1/saved-listings/{$listing->uuid}");

    $response->assertNoContent();
    $this->assertSoftDeleted('saved_listings', [
        'user_id' => $user->id,
        'market_activity_id' => $listing->id,
    ]);
});

it('requires authentication for saved listings', function () {
    $response = $this->getJson('/api/v1/saved-listings');

    $response->assertUnauthorized();
});
