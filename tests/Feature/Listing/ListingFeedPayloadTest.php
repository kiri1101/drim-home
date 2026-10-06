<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Create an active listing whose property carries visible and concealed media.
 *
 * Concealed rows are created first when requested, so they hold the lowest ids
 * and would be returned by an unfiltered limit(3) — the filter has to earn it.
 */
function activeListingWithMedia(int $mediaCount, int $concealed = 0, ?User $agent = null): MarketActivity
{
    $agent ??= User::factory()->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    if ($concealed > 0) {
        Media::factory()->count($concealed)->create([
            'mediable_type' => Property::class,
            'mediable_id' => $property->id,
            'concealed_at' => now(),
        ]);
    }

    Media::factory()->count($mediaCount)->create([
        'mediable_type' => Property::class,
        'mediable_id' => $property->id,
    ]);

    return MarketActivity::factory()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
        'status' => MarketActivityStatus::ACTIVE,
    ]);
}

it('returns at most three media per listing in the feed', function (): void {
    activeListingWithMedia(12);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect($response->json('data.0.property.media'))->toHaveCount(3);
});

it('limits media per listing, not across the whole page', function (): void {
    activeListingWithMedia(5);
    activeListingWithMedia(5);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect($response->json('data.0.property.media'))->toHaveCount(3)
        ->and($response->json('data.1.property.media'))->toHaveCount(3);
});

it('reports the full photo count so the tile ladder can choose a shape', function (): void {
    activeListingWithMedia(12);

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonPath('data.0.property.media_count', 12);
});

it('excludes concealed media from both the payload and the count', function (): void {
    $listing = activeListingWithMedia(4, concealed: 3);
    $visibleIds = Media::query()
        ->where('mediable_id', $listing->property_id)
        ->whereNull('concealed_at')
        ->orderBy('id')
        ->limit(3)
        ->pluck('uuid')
        ->all();

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect($response->json('data.0.property.media_count'))->toBe(4)
        ->and(collect($response->json('data.0.property.media'))->pluck('id')->all())->toBe($visibleIds);
});

it('survives a listing whose property has no media at all', function (): void {
    activeListingWithMedia(0);

    $this->getJson('/api/v1/listings')
        ->assertOk()
        ->assertJsonPath('data.0.property.media', [])
        ->assertJsonPath('data.0.property.media_count', 0);
});

it('does not ship amenities in the feed, which no tile renders', function (): void {
    activeListingWithMedia(3);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect($response->json('data.0.property'))->not->toHaveKey('amenities');
});

it('limits media and reports a count on the public agent profile listings too', function (): void {
    $this->seed(RoleSeeder::class);
    $agent = User::factory()->withRole('agent')->identityVerified()->publishingEnabled()->create();
    activeListingWithMedia(12, concealed: 2, agent: $agent);

    $response = $this->getJson("/api/v1/agents/{$agent->uuid}/listings")->assertOk();

    expect($response->json('data.0.property.media'))->toHaveCount(3)
        ->and($response->json('data.0.property.media_count'))->toBe(12)
        ->and($response->json('data.0.property'))->not->toHaveKey('amenities');
});

it('still returns amenities and all media on the detail endpoint', function (): void {
    $listing = activeListingWithMedia(12);

    $response = $this->getJson("/api/v1/listings/{$listing->uuid}")->assertOk();

    expect($response->json('data.property'))->toHaveKey('amenities')
        ->and($response->json('data.property.media'))->toHaveCount(12);
});

it('leads with the cover photo even when it is not the first upload', function (): void {
    $listing = activeListingWithMedia(0);
    $media = Media::factory()->count(5)->create([
        'mediable_type' => Property::class,
        'mediable_id' => $listing->property_id,
    ])->values();
    $media[2]->update(['is_primary' => true]);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect(collect($response->json('data.0.property.media'))->pluck('id')->all())
        ->toBe([$media[2]->uuid, $media[0]->uuid, $media[1]->uuid]);
});

it('orders non-primary media by their display position before upload order', function (): void {
    $listing = activeListingWithMedia(0);
    $first = Media::factory()->create([
        'mediable_type' => Property::class,
        'mediable_id' => $listing->property_id,
        'order' => 5,
    ]);
    $second = Media::factory()->create([
        'mediable_type' => Property::class,
        'mediable_id' => $listing->property_id,
        'order' => 1,
    ]);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect(collect($response->json('data.0.property.media'))->pluck('id')->all())
        ->toBe([$second->uuid, $first->uuid]);
});
