<?php

declare(strict_types=1);

use App\Enums\AuditAction;
use App\Models\Amenity;
use App\Models\AmenityCategory;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use App\Services\Admin\UserModerationService;
use App\Services\Listing\CatalogueCache;
use App\Services\Listing\ListingService;
use App\Services\Listing\ListingTakedownService;
use App\Services\Listing\PropertyService;
use Database\Seeders\RoleSeeder;
use Illuminate\Cache\ArrayStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Every write that changes what the public catalogue shows empties its cache
 * (Phase C1, spec §2). Model events cover Eloquent writes; the two bulk
 * statements that fire none bump by hand. A bump waits for its transaction.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
    Notification::fake();
    config(['media.min_photos_to_publish' => 0]);
});

/** Asserts that the write empties the family: its version moves. */
function expectToEmpty(string $family, Closure $write): void
{
    $catalogue = app(CatalogueCache::class);
    $before = $catalogue->version($family);

    $write();

    expect($catalogue->version($family))->toBeGreaterThan($before, "the write left the {$family} cache in place");
}

function catalogueAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

/** A live listing on a photo-less property the agent owns. */
function liveListingOf(User $agent): MarketActivity
{
    return MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'property_id' => Property::factory()->create(['owner_id' => $agent->id])->id,
    ]);
}

it('shows a newly published listing on the very next request', function (): void {
    $agent = catalogueAgent();
    $listing = MarketActivity::factory()->draft()->create([
        'user_id' => $agent->id,
        'property_id' => Property::factory()->create(['owner_id' => $agent->id])->id,
    ]);

    $this->getJson('/api/v1/listings')->assertJsonPath('meta.total', 0);

    app(ListingService::class)->publish($listing->fresh());

    expect($this->getJson('/api/v1/listings')->json('data.*.id'))->toBe([$listing->uuid]);
});

it('drops an archived listing from the very next feed', function (): void {
    $listing = liveListingOf(catalogueAgent());
    $this->getJson('/api/v1/listings')->assertJsonPath('meta.total', 1);

    app(ListingService::class)->archive($listing);

    $this->getJson('/api/v1/listings')->assertJsonPath('meta.total', 0);
});

it('empties the listings cache when a listing is updated', function (): void {
    $listing = liveListingOf(catalogueAgent());

    expectToEmpty(CatalogueCache::LISTINGS, fn () => app(ListingService::class)->update($listing, ['price' => 123456]));
});

it('empties the listings cache when a listing is concluded', function (): void {
    $listing = liveListingOf(catalogueAgent());

    expectToEmpty(CatalogueCache::LISTINGS, fn () => app(ListingService::class)->conclude($listing));
});

it('empties the listings cache when a listing is deleted', function (): void {
    $listing = liveListingOf(catalogueAgent());

    expectToEmpty(CatalogueCache::LISTINGS, fn () => app(ListingService::class)->delete($listing));
});

it('empties the listings cache when a deleted listing is restored', function (): void {
    $listing = liveListingOf(catalogueAgent());
    $listing->deleteQuietly();

    expectToEmpty(CatalogueCache::LISTINGS, fn () => $listing->restore());
});

it('empties the listings cache when only a property\'s amenities change', function (): void {
    $property = Property::factory()->create();
    $amenity = Amenity::factory()->create();

    expectToEmpty(CatalogueCache::LISTINGS, fn () => app(PropertyService::class)->update($property, ['amenity_ids' => [$amenity->uuid]]));
});

it('empties the listings cache when a photo is added, concealed or removed', function (): void {
    $property = Property::factory()->create();

    expectToEmpty(CatalogueCache::LISTINGS, fn () => Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $property->id]));

    $media = Media::query()->firstOrFail();

    expectToEmpty(CatalogueCache::LISTINGS, fn () => $media->forceFill(['concealed_at' => now()])->save());
    expectToEmpty(CatalogueCache::LISTINGS, fn () => $media->delete());
});

it('empties the listings cache when a location is renamed', function (): void {
    $location = Location::factory()->create();

    expectToEmpty(CatalogueCache::LISTINGS, fn () => $location->forceFill(['name' => 'Bonapriso Nord'])->save());
});

it('empties both families when a property type is renamed, whose name every listing carries', function (): void {
    $type = PropertyType::factory()->create();

    expectToEmpty(CatalogueCache::REFERENCE, fn () => $type->forceFill(['name' => 'Duplex'])->save());
    expectToEmpty(CatalogueCache::LISTINGS, fn () => $type->forceFill(['name' => 'Triplex'])->save());
});

it('shows a renamed property type on the very next request', function (): void {
    $type = PropertyType::factory()->create(['name' => 'Duplex']);
    $this->getJson('/api/v1/property-types')->assertJsonPath('data.0.name', 'Duplex');

    $type->forceFill(['name' => 'Triplex'])->save();

    $this->getJson('/api/v1/property-types')->assertJsonPath('data.0.name', 'Triplex');
});

it('empties the reference cache when an amenity or a category is switched off', function (): void {
    $amenity = Amenity::factory()->create();
    $category = AmenityCategory::factory()->create();

    expectToEmpty(CatalogueCache::REFERENCE, fn () => $amenity->forceFill(['is_active' => false])->save());
    expectToEmpty(CatalogueCache::REFERENCE, fn () => $category->forceFill(['is_active' => false])->save());
});

it('empties the listings cache when an agent is suspended, although the archive is one bulk statement', function (): void {
    // The listing has no photos. Concealing one would save a Media row and
    // bump on its own, and the test would pass without the bump it guards.
    $agent = catalogueAgent();
    liveListingOf($agent);
    $admin = User::factory()->withRole('admin')->create();

    expectToEmpty(CatalogueCache::LISTINGS, fn () => app(UserModerationService::class)->suspend($agent, $admin, 'Phase C1 test'));
});

it('still takes a suspended agent\'s photos down and audits it when the cache fails mid-bump', function (): void {
    // The cache exists for speed: a Redis error while emptying it must never skip
    // the #113 photo takedown or the audit row that follow the bump.
    Exceptions::fake();
    $agent = catalogueAgent();
    $listing = liveListingOf($agent);
    $photo = Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $listing->property_id, 'processed_at' => now()]);
    $admin = User::factory()->withRole('admin')->create();
    // A working store whose increment fails, as Redis does when it drops mid-operation.
    Cache::extend('flaky', fn () => Cache::repository(new class extends ArrayStore
    {
        public function increment($key, $value = 1): never
        {
            throw new RuntimeException('Redis went away');
        }
    }));
    config(['cache.stores.flaky' => ['driver' => 'flaky'], 'cache.default' => 'flaky']);

    app(UserModerationService::class)->suspend($agent, $admin, 'Phase C1 test');

    expect($photo->fresh()->concealed_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', AuditAction::UserSuspended->value)->exists())->toBeTrue();
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Redis went away');
});

it('empties the listings cache when live listings go back to draft through one raw UPDATE', function (): void {
    $agent = catalogueAgent();
    liveListingOf($agent);

    expectToEmpty(CatalogueCache::LISTINGS, fn () => app(ListingTakedownService::class)->returnLiveListingsToDraft($agent));
});

it('holds a bump back until its transaction commits', function (): void {
    $listing = liveListingOf(catalogueAgent());
    $catalogue = app(CatalogueCache::class);
    $before = $catalogue->version(CatalogueCache::LISTINGS);

    DB::transaction(function () use ($listing, $catalogue, $before): void {
        $listing->update(['price' => 99999]);

        expect($catalogue->version(CatalogueCache::LISTINGS))->toBe($before);
    });

    expect($catalogue->version(CatalogueCache::LISTINGS))->toBeGreaterThan($before);
});

it('leaves the cache in place when the write is rolled back', function (): void {
    $listing = liveListingOf(catalogueAgent());
    $catalogue = app(CatalogueCache::class);
    $before = $catalogue->version(CatalogueCache::LISTINGS);

    try {
        DB::transaction(function () use ($listing): void {
            $listing->update(['price' => 99999]);

            throw new RuntimeException('roll back');
        });
    } catch (RuntimeException) {
        // expected
    }

    expect($catalogue->version(CatalogueCache::LISTINGS))->toBe($before);
});

it('bumps each family once for a whole batch of writes', function (): void {
    $catalogue = app(CatalogueCache::class);
    $before = $catalogue->version(CatalogueCache::LISTINGS);

    $catalogue->batch(fn () => MarketActivity::factory()->active()->count(3)->create());

    expect($catalogue->version(CatalogueCache::LISTINGS))->toBe($before + 1);
});
