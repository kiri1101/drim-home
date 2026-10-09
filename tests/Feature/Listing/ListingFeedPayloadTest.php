<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\Amenity;
use App\Models\AmenityCategory;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Sequence;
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

/**
 * Five photos on a listing's property with `order` 0..4 in upload order, the
 * last of them chosen as the cover.
 *
 * The cover is deliberately the fifth upload with the highest `order`: it then
 * sits outside the lowest three ids (so limit-then-sort drops it) and last by
 * position (so sorting `order` before `is_primary` puts it last). Only the
 * correct precedence, applied inside the per-parent window, leads with it.
 *
 * @return Collection<int, Media>
 */
function photosWithLateCover(MarketActivity $listing): Collection
{
    $media = Media::factory()
        ->count(5)
        ->sequence(fn (Sequence $sequence): array => ['order' => $sequence->index])
        ->create([
            'mediable_type' => Property::class,
            'mediable_id' => $listing->property_id,
        ])
        ->values();

    $media[4]->update(['is_primary' => true]);

    return $media;
}

it('leads with the cover photo even when it is not the first upload', function (): void {
    $listing = activeListingWithMedia(0);
    $media = photosWithLateCover($listing);

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect(collect($response->json('data.0.property.media'))->pluck('id')->all())
        ->toBe([$media[4]->uuid, $media[0]->uuid, $media[1]->uuid]);
});

it('leads the detail gallery with the cover, then follows display position', function (): void {
    $listing = activeListingWithMedia(0);
    $media = photosWithLateCover($listing);

    $response = $this->getJson("/api/v1/listings/{$listing->uuid}")->assertOk();

    expect(collect($response->json('data.property.media'))->pluck('id')->all())
        ->toBe([$media[4]->uuid, $media[0]->uuid, $media[1]->uuid, $media[2]->uuid, $media[3]->uuid]);
});

it('leaves concealed media out of the detail payload', function (): void {
    $listing = activeListingWithMedia(3, concealed: 2);
    $visible = Media::query()
        ->where('mediable_id', $listing->property_id)
        ->whereNull('concealed_at')
        ->orderBy('id')
        ->pluck('uuid')
        ->all();

    $listingPhoto = Media::factory()->create(['mediable_type' => MarketActivity::class, 'mediable_id' => $listing->id]);
    Media::factory()->create(['mediable_type' => MarketActivity::class, 'mediable_id' => $listing->id, 'concealed_at' => now()]);

    $response = $this->getJson("/api/v1/listings/{$listing->uuid}")->assertOk();

    expect(collect($response->json('data.property.media'))->pluck('id')->all())->toBe($visible)
        ->and(collect($response->json('data.media'))->pluck('id')->all())->toBe([$listingPhoto->uuid]);
});

it('carries the agent profile on the detail, for the agent card', function (): void {
    $agent = User::factory()->create();
    $agent->profile->update(['agency_name' => 'Wouri Immobilier']);
    $listing = activeListingWithMedia(1, agent: $agent);

    $this->getJson("/api/v1/listings/{$listing->uuid}")
        ->assertOk()
        ->assertJsonPath('data.user.profile.agency_name', 'Wouri Immobilier')
        ->assertJsonPath('data.user.profile.country.iso_code', 'CM');
});

it('lists amenities on the detail by name, whatever order they were attached in', function (): void {
    $listing = activeListingWithMedia(1);
    $category = AmenityCategory::factory()->create();

    // Ids ascend while names descend, so neither insertion nor id order is alphabetical.
    foreach (['Piscine', 'Gardien', 'Balcon'] as $name) {
        $amenity = Amenity::factory()->create(['name' => $name, 'amenity_category_id' => $category->id]);
        $listing->property->amenities()->attach($amenity->id);
    }

    $response = $this->getJson("/api/v1/listings/{$listing->uuid}")->assertOk();

    expect(collect($response->json('data.property.amenities'))->pluck('name')->all())
        ->toBe(['Balcon', 'Gardien', 'Piscine']);
});

it('leads a tile with a photo when a video was uploaded first and became the cover', function (): void {
    $listing = activeListingWithMedia(0);
    Media::factory()->video()->primary()->create([
        'mediable_type' => Property::class,
        'mediable_id' => $listing->property_id,
        'order' => 0,
    ]);
    $photos = Media::factory()
        ->count(4)
        ->sequence(fn (Sequence $sequence): array => ['order' => $sequence->index + 1])
        ->create([
            'mediable_type' => Property::class,
            'mediable_id' => $listing->property_id,
        ])
        ->values();

    $response = $this->getJson('/api/v1/listings')->assertOk();

    expect(collect($response->json('data.0.property.media'))->pluck('id')->all())
        ->toBe([$photos[0]->uuid, $photos[1]->uuid, $photos[2]->uuid])
        ->and($response->json('data.0.property.media_count'))->toBe(4);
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
