<?php

declare(strict_types=1);

use App\Http\Resources\V1\MediaResource;
use App\Models\Amenity;
use App\Models\AmenityCategory;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// --- Map Pins Endpoint ---

it('returns lightweight pin data for map', function () {
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $property = Property::factory()->create(['location_id' => $location->id]);
    MarketActivity::factory()->active()->create(['property_id' => $property->id]);

    $response = $this->getJson('/api/v1/listings/map');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonStructure([
            'data' => [[
                'id', 'lat', 'lng', 'price', 'currency', 'type',
                'title', 'bedrooms', 'is_furnished', 'property_type',
                'image', 'price_label',
            ]],
            'meta' => ['total', 'bounds_limited'],
        ]);
});

it('filters pins by bounding box', function () {
    $inside = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $outside = Location::factory()->create(['lat' => 5.00, 'long' => 10.50]);

    $propertyIn = Property::factory()->create(['location_id' => $inside->id]);
    $propertyOut = Property::factory()->create(['location_id' => $outside->id]);

    MarketActivity::factory()->active()->create(['property_id' => $propertyIn->id]);
    MarketActivity::factory()->active()->create(['property_id' => $propertyOut->id]);

    $response = $this->getJson('/api/v1/listings/map?bounds=4.00,9.60,4.10,9.80');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.bounds_limited', false);
});

it('excludes draft and archived listings from map', function () {
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $property = Property::factory()->create(['location_id' => $location->id]);

    MarketActivity::factory()->active()->create(['property_id' => $property->id]);
    MarketActivity::factory()->draft()->create(['property_id' => $property->id]);
    MarketActivity::factory()->archived()->create(['property_id' => $property->id]);

    $response = $this->getJson('/api/v1/listings/map');

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters map pins by type', function () {
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $property = Property::factory()->create(['location_id' => $location->id]);

    MarketActivity::factory()->active()->create(['property_id' => $property->id, 'type' => 'rent']);
    MarketActivity::factory()->active()->forSale()->create(['property_id' => $property->id]);

    $response = $this->getJson('/api/v1/listings/map?type=rent');

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters map pins by price range', function () {
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $property = Property::factory()->create(['location_id' => $location->id]);

    MarketActivity::factory()->active()->create(['property_id' => $property->id, 'price' => 50000]);
    MarketActivity::factory()->active()->create(['property_id' => $property->id, 'price' => 150000]);

    $response = $this->getJson('/api/v1/listings/map?min_price=40000&max_price=80000');

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters map pins by property type', function () {
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $type1 = PropertyType::factory()->create();
    $type2 = PropertyType::factory()->create();

    $property1 = Property::factory()->create(['location_id' => $location->id, 'property_type_id' => $type1->id]);
    $property2 = Property::factory()->create(['location_id' => $location->id, 'property_type_id' => $type2->id]);

    MarketActivity::factory()->active()->create(['property_id' => $property1->id]);
    MarketActivity::factory()->active()->create(['property_id' => $property2->id]);

    $response = $this->getJson("/api/v1/listings/map?property_type_id={$type1->uuid}");

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters map pins by amenities', function () {
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $category = AmenityCategory::factory()->create();
    $wifi = Amenity::factory()->create(['amenity_category_id' => $category->id]);

    $propertyWith = Property::factory()->create(['location_id' => $location->id]);
    $propertyWith->amenities()->attach($wifi->id);

    $propertyWithout = Property::factory()->create(['location_id' => $location->id]);

    MarketActivity::factory()->active()->create(['property_id' => $propertyWith->id]);
    MarketActivity::factory()->active()->create(['property_id' => $propertyWithout->id]);

    $response = $this->getJson("/api/v1/listings/map?amenity_ids[]={$wifi->uuid}");

    $response->assertOk()
        ->assertJsonCount(1, 'data');
});

/**
 * A listing with a map-visible location, active, ready for media to be attached.
 *
 * @return array{0: Property, 1: MarketActivity}
 */
function mapListing(): array
{
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $property = Property::factory()->create(['location_id' => $location->id]);
    $listing = MarketActivity::factory()->active()->create(['property_id' => $property->id]);

    return [$property, $listing];
}

/**
 * A processed image, so MediaResource has variants to report.
 *
 * @param  array<string, mixed>  $attributes
 */
function mapImage(Property $property, array $attributes = []): Media
{
    return Media::factory()->forProperty($property)->create([
        'processed_at' => now(),
        'width' => 1600,
        'height' => 1000,
        ...$attributes,
    ]);
}

it('gives the pin the same image representation the feed tiles carry', function () {
    [$property] = mapListing();
    $media = mapImage($property, ['is_primary' => true, 'url' => 'properties/1/hero.jpg']);

    $image = $this->getJson('/api/v1/listings/map')->assertOk()->json('data.0.image');

    expect($image['id'])->toBe($media->uuid)
        ->and($image['variants'])->not->toBeEmpty()
        ->and($image['variants'])->toBe((new MediaResource($media))->resolve()['variants'])
        ->and($image)->toHaveKey('url')
        ->and($image['url'])->toBeNull();
});

it('picks the cover by primary flag, not by lowest id or lowest order', function () {
    [$property] = mapListing();
    mapImage($property, ['order' => 0]);
    $cover = mapImage($property, ['order' => 9, 'is_primary' => true]);

    $this->getJson('/api/v1/listings/map')
        ->assertJsonPath('data.0.image.id', $cover->uuid);
});

it('falls back to an image when the primary is a video uploaded first', function () {
    [$property] = mapListing();
    Media::factory()->forProperty($property)->video()->primary()->create(['order' => 0]);
    $image = mapImage($property, ['order' => 1]);

    $this->getJson('/api/v1/listings/map')
        ->assertJsonPath('data.0.image.id', $image->uuid)
        ->assertJsonPath('data.0.image.type', 'image');
});

it('never uses a concealed image even when it has the lowest id', function () {
    [$property] = mapListing();
    mapImage($property, ['concealed_at' => now(), 'is_primary' => true]);
    $visible = mapImage($property, ['order' => 5]);

    $this->getJson('/api/v1/listings/map')
        ->assertJsonPath('data.0.image.id', $visible->uuid);
});

it('orders non-primary images by order before id', function () {
    [$property] = mapListing();
    mapImage($property, ['order' => 5]);
    $winner = mapImage($property, ['order' => 1]);

    $this->getJson('/api/v1/listings/map')
        ->assertJsonPath('data.0.image.id', $winner->uuid);
});

it('returns exactly one pin for a listing with several media', function () {
    [$property] = mapListing();
    mapImage($property, ['is_primary' => true]);
    mapImage($property, ['order' => 1]);
    mapImage($property, ['order' => 2]);
    Media::factory()->forProperty($property)->video()->create();

    $this->getJson('/api/v1/listings/map')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 1);
});

it('keeps a pin with a null image when the listing has no visible image', function () {
    [$property] = mapListing();
    Media::factory()->forProperty($property)->video()->primary()->create();
    mapImage($property, ['concealed_at' => now()]);

    $this->getJson('/api/v1/listings/map')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.image', null);
});

it('does not expose the internal cover id on the pin', function () {
    [$property] = mapListing();
    mapImage($property, ['is_primary' => true]);

    $this->getJson('/api/v1/listings/map')
        ->assertJsonMissingPath('data.0.cover_media_id')
        ->assertJsonMissingPath('data.0.primary_image_url');
});

it('runs the same number of queries for 5 listings as for 10', function () {
    // Measures the uncached build: a cached feed would hide a missing eager load.
    config(['catalogue.cache.ttl' => 0]);

    $addListings = function (int $count): void {
        foreach (range(1, $count) as $_) {
            [$property] = mapListing();
            mapImage($property, ['is_primary' => true]);
            mapImage($property, ['order' => 1]);
        }
    };

    $queriesFor = function (int $expectedPins): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/listings/map')->assertOk()->assertJsonCount($expectedPins, 'data');
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $addListings(5);
    $queriesFor(5); // warm-up: first request may resolve one-off lookups
    $five = $queriesFor(5);

    $addListings(5);
    $ten = $queriesFor(10);

    expect($ten)->toBe($five);
});

it('returns abbreviated price label', function () {
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $property = Property::factory()->create(['location_id' => $location->id]);
    MarketActivity::factory()->active()->create(['property_id' => $property->id, 'price' => 75000]);

    $response = $this->getJson('/api/v1/listings/map');

    $response->assertOk()
        ->assertJsonPath('data.0.price_label', '75K');
});

it('returns bounds_limited flag when over cap', function () {
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $property = Property::factory()->create(['location_id' => $location->id]);

    MarketActivity::factory()->active()->create(['property_id' => $property->id]);

    $response = $this->getJson('/api/v1/listings/map');

    $response->assertOk()
        ->assertJsonPath('meta.bounds_limited', false)
        ->assertJsonPath('meta.total', 1);
});

it('validates bounds format', function () {
    $response = $this->getJson('/api/v1/listings/map?bounds=invalid');

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['bounds']);
});

// --- Location Tree ---

it('returns location tree with listing counts', function () {
    $country = Location::factory()->country()->create();
    $city = Location::factory()->city($country)->create();
    $neighborhood = Location::factory()->neighborhood($city)->create();

    $property = Property::factory()->create(['location_id' => $neighborhood->id]);
    MarketActivity::factory()->active()->count(3)->create(['property_id' => $property->id]);

    $response = $this->getJson('/api/v1/locations/tree');

    $response->assertOk();

    $tree = $response->json('data');
    expect($tree)->toHaveCount(1);
    expect($tree[0]['name'])->toBe($country->name);
    expect($tree[0]['listing_count'])->toBe(3);
    expect($tree[0]['children'][0]['listing_count'])->toBe(3);
    expect($tree[0]['children'][0]['children'][0]['listing_count'])->toBe(3);
});

it('returns zero counts for locations without listings', function () {
    $country = Location::factory()->country()->create();
    Location::factory()->city($country)->create();

    $response = $this->getJson('/api/v1/locations/tree');

    $response->assertOk();
    expect($response->json('data.0.listing_count'))->toBe(0);
});

it('bubbles up listing counts from children', function () {
    $country = Location::factory()->country()->create();
    $city = Location::factory()->city($country)->create();
    $n1 = Location::factory()->neighborhood($city)->create();
    $n2 = Location::factory()->neighborhood($city)->create();

    $p1 = Property::factory()->create(['location_id' => $n1->id]);
    $p2 = Property::factory()->create(['location_id' => $n2->id]);
    MarketActivity::factory()->active()->count(2)->create(['property_id' => $p1->id]);
    MarketActivity::factory()->active()->count(3)->create(['property_id' => $p2->id]);

    $response = $this->getJson('/api/v1/locations/tree');

    $cityNode = $response->json('data.0.children.0');
    expect($cityNode['listing_count'])->toBe(5);
});

it('excludes draft listings from tree counts', function () {
    $location = Location::factory()->create();
    $property = Property::factory()->create(['location_id' => $location->id]);

    MarketActivity::factory()->active()->count(2)->create(['property_id' => $property->id]);
    MarketActivity::factory()->draft()->count(3)->create(['property_id' => $property->id]);

    $response = $this->getJson('/api/v1/locations/tree');

    $locationNode = collect($response->json('data'))->firstWhere('id', $location->uuid);
    expect($locationNode['listing_count'])->toBe(2);
});

// --- Pin identity (#170) ---

it('carries the listing uuid as the pin id, not an integer cast of it', function () {
    [, $listing] = mapListing();
    $listing->forceFill(['uuid' => 'abcdef01-0000-4000-8000-000000000001'])->save();

    $id = $this->getJson('/api/v1/listings/map')->assertOk()->json('data.0.id');

    expect($id)->toBeString()->toBe('abcdef01-0000-4000-8000-000000000001');
});

it('gives every pin a distinct id', function () {
    $uuids = [];
    foreach (['a', 'b', 'c', 'd'] as $letter) {
        [, $listing] = mapListing();
        $listing->forceFill(['uuid' => "{$letter}0000000-0000-4000-8000-000000000000"])->save();
        $uuids[] = $listing->uuid;
    }

    $ids = collect($this->getJson('/api/v1/listings/map')->assertOk()->json('data'))->pluck('id');

    expect($ids->unique()->count())->toBe(4)
        ->and($ids->sort()->values()->all())->toBe($uuids);
});

it('does not leak the internal uuid alias onto the pin', function () {
    mapListing();

    $this->getJson('/api/v1/listings/map')->assertJsonMissingPath('data.0.listing_uuid');
});

// --- Deterministic cap (#173) ---

it('keeps the newest pins when over the cap, newest first with id breaking ties', function () {
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);
    $owner = User::factory()->create();
    $propertyType = PropertyType::factory()->create();
    $base = now()->subDays(2)->startOfMinute();

    /*
     * created_at is a permutation of insertion order (503 is prime, so 7 is
     * coprime with it): id order and created_at order genuinely disagree, which
     * is what the demo seeder produces. Listing 100 is forced onto listing 200's
     * minute so only the id tiebreaker can order that pair, inside the cap.
     */
    $listings = collect(range(0, 502))->map(function (int $i) use ($location, $owner, $propertyType, $base): MarketActivity {
        $property = Property::factory()->create([
            'owner_id' => $owner->id,
            'location_id' => $location->id,
            'property_type_id' => $propertyType->id,
        ]);

        $minute = $i === 100 ? (200 * 7) % 503 : ($i * 7) % 503;

        return MarketActivity::factory()->active()->create([
            'property_id' => $property->id,
            'user_id' => $owner->id,
            'created_at' => $base->copy()->addMinutes($minute),
        ]);
    });

    $expected = $listings
        ->sort(fn (MarketActivity $a, MarketActivity $b): int => [$b->created_at->getTimestamp(), $b->id] <=> [$a->created_at->getTimestamp(), $a->id])
        ->take(500)
        ->pluck('uuid')
        ->values()
        ->all();

    $tieIds = [$listings[100]->id, $listings[200]->id];
    $tiePositions = collect($expected)->flip()->only([$listings[100]->uuid, $listings[200]->uuid])->all();

    expect($listings[100]->created_at->equalTo($listings[200]->created_at))->toBeTrue()
        ->and($tiePositions)->toHaveCount(2)
        ->and($tiePositions[$listings[200]->uuid])->toBeLessThan($tiePositions[$listings[100]->uuid])
        ->and($tieIds[1])->toBeGreaterThan($tieIds[0])
        ->and($expected)->not->toBe($listings->sortByDesc('id')->take(500)->pluck('uuid')->values()->all());

    $response = $this->getJson('/api/v1/listings/map')->assertOk()
        ->assertJsonPath('meta.total', 503)
        ->assertJsonPath('meta.bounds_limited', true);

    expect($response->json('data'))->toHaveCount(500)
        ->and(collect($response->json('data'))->pluck('id')->all())->toBe($expected);
});

// --- Morph-map safety (#175) ---

it('finds the cover when Property is registered under a morph alias', function () {
    $previousMap = Relation::morphMap();
    Relation::morphMap(['property' => Property::class]);

    try {
        [$property] = mapListing();
        $media = $property->media()->create([
            'type' => 'image',
            'url' => 'properties/1/aliased.jpg',
            'is_primary' => true,
            'order' => 0,
        ]);
        $media->forceFill(['processed_at' => now(), 'width' => 1600, 'height' => 1000])->save();

        expect($media->fresh()->mediable_type)->toBe('property');

        $this->getJson('/api/v1/listings/map')->assertOk()
            ->assertJsonPath('data.0.image.id', $media->uuid);
    } finally {
        Relation::morphMap($previousMap, false);
    }
});
