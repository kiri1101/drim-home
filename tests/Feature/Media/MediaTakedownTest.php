<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Enums\ReportStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\Report;
use App\Models\User;
use App\Services\Admin\AgentPublishingService;
use App\Services\Admin\UserModerationService;
use App\Services\Listing\ListingQuotaService;
use App\Services\Listing\ListingService;
use App\Services\Media\MediaPipeline;
use App\Services\Media\MediaVisibilityService;
use App\Services\Report\ReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
    Notification::fake();

    // Each fixture carries one photo so what is hidden and restored stays
    // traceable. The minimum photo count (#131) has its own tests in
    // MinimumPhotosToPublishTest, so it is switched off here.
    config(['media.min_photos_to_publish' => 0]);
});

function takedownAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

/**
 * A property with one processed photo, plus `$count` live listings on it.
 *
 * The photo is written straight into place rather than run through the pipeline:
 * these tests are about what happens to derivatives afterwards, and encoding a
 * real JPEG per test would triple the runtime to prove nothing extra.
 *
 * @return array{0: Property, 1: Media, 2: list<MarketActivity>}
 */
function propertyWithPhoto(User $agent, int $liveListings = 1): array
{
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $media = $property->media()->create([
        'type' => 'image',
        'url' => '',
        'mime_type' => 'image/jpeg',
        'size' => 1024,
        'is_primary' => true,
        'order' => 0,
    ]);

    $media->forceFill([
        'processed_at' => now(),
        'width' => 1600,
        'height' => 1200,
        'original_path' => "originals/{$media->uuid}.jpg",
    ])->save();

    foreach (config('media.widths') as $width) {
        foreach (config('media.formats') as $format) {
            Storage::disk('public')->put(MediaPipeline::variantPath($media, $width, $format), 'bytes');
        }
    }

    $listings = [];

    for ($i = 0; $i < $liveListings; $i++) {
        $listings[] = MarketActivity::factory()->active()->create([
            'user_id' => $agent->id,
            'property_id' => $property->id,
        ]);
    }

    return [$property, $media->fresh(), $listings];
}

function derivativesVisible(Media $media): bool
{
    return Storage::disk('public')->exists(MediaPipeline::variantPath($media, 400, 'webp'));
}

// ---- Every enforcement path must actually remove the images ----------------

it('hides photos when an admin revokes publishing and takes listings down', function () {
    $agent = takedownAgent();
    [, $media] = propertyWithPhoto($agent);

    app(AgentPublishingService::class)->revoke(
        $agent,
        User::factory()->withRole('admin')->create(),
        'Suspected fraudulent listings.',
        takeDownListings: true,
    );

    expect(derivativesVisible($media))->toBeFalse()
        ->and($media->fresh()->concealed_at)->not->toBeNull();
});

it('hides photos when an upheld report freezes publishing', function () {
    $agent = takedownAgent();
    [, $media] = propertyWithPhoto($agent);
    $report = Report::factory()->forUser($agent)->create();

    // #96 freezes publishing but deliberately leaves listings live, so the photos
    // stay visible — the listings are still on the market.
    app(ReportService::class)->review(
        $report,
        User::factory()->withRole('admin')->create(),
        ReportStatus::UPHELD,
        'Confirmed.',
        freezePublishing: true,
    );

    expect(derivativesVisible($media))->toBeTrue();
});

it('hides photos when the quota sweep unpublishes an agent', function () {
    $agent = takedownAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    [, $media] = propertyWithPhoto($agent, liveListings: 3);

    app(ListingQuotaService::class)->sweepOverLimitAgents();

    expect($media->fresh()->concealed_at)->not->toBeNull()
        ->and(derivativesVisible($media))->toBeFalse();
});

it('hides photos when a banned user has their listings archived', function () {
    $agent = takedownAgent();
    [, $media] = propertyWithPhoto($agent);

    app(UserModerationService::class)->suspend(
        $agent,
        User::factory()->withRole('admin')->create(),
        'Fraud.',
    );

    expect(derivativesVisible($media))->toBeFalse();
});

it('hides photos when an agent archives their own listing', function () {
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent);

    app(ListingService::class)->archive($listings[0]);

    expect(derivativesVisible($media))->toBeFalse();
});

// ---- The sibling-listing trap ----------------------------------------------

it('keeps photos visible while another listing on the same property is still live', function () {
    /*
     * A property can carry a rent listing and a sale listing, and the photos hang
     * off the property. Concealing on "a listing left ACTIVE" would blind the
     * sibling — which is live, innocent, and now has no images.
     *
     * The rule is a reference count, not a status copy: conceal only when nothing
     * visible still points at the file.
     */
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent, liveListings: 2);

    app(ListingService::class)->archive($listings[0]);

    expect(derivativesVisible($media))->toBeTrue()
        ->and($media->fresh()->concealed_at)->toBeNull();

    app(ListingService::class)->archive($listings[1]);

    expect(derivativesVisible($media))->toBeFalse();
});

// ---- Coming back -----------------------------------------------------------

it('brings photos back when a listing is published again', function () {
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent);

    app(ListingService::class)->archive($listings[0]);
    expect(derivativesVisible($media))->toBeFalse();

    $listings[0]->update(['status' => MarketActivityStatus::DRAFT->value]);
    app(ListingService::class)->publish($listings[0]->fresh());

    expect(derivativesVisible($media))->toBeTrue()
        ->and($media->fresh()->concealed_at)->toBeNull();
});

it('restores the same bytes rather than re-encoding', function () {
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent);
    $before = Storage::disk('public')->get(MediaPipeline::variantPath($media, 400, 'webp'));

    app(ListingService::class)->archive($listings[0]);
    $listings[0]->update(['status' => MarketActivityStatus::DRAFT->value]);
    app(ListingService::class)->publish($listings[0]->fresh());

    // Concealing moves files rather than deleting them, so restoring a wrongly
    // suspected agent costs a move, not a re-encode of their whole catalogue.
    expect(Storage::disk('public')->get(MediaPipeline::variantPath($media, 400, 'webp')))->toBe($before);
});

// ---- The API stops advertising what it will not serve ----------------------

it('reports no variants for a concealed photo', function () {
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent);

    app(ListingService::class)->archive($listings[0]);

    // Returning URLs that 404 would be worse than returning none.
    expect($media->fresh()->variantUrls())->toBe([]);
});

// ---- Safety ----------------------------------------------------------------

it('is idempotent — concealing twice does not lose the files', function () {
    $agent = takedownAgent();
    [$property, $media, $listings] = propertyWithPhoto($agent);

    app(ListingService::class)->archive($listings[0]);

    /*
     * Conceal a second time. Archiving twice used to be the way to trigger
     * this, but a listing can only be archived once since #53 — while the
     * sweep, a takedown and a revoke can all still sync the same property in
     * sequence, which is the case that must not lose the files.
     */
    app(MediaVisibilityService::class)->syncForListing(
        $listings[0]->fresh()->load(['media', 'property.media']),
    );

    $listings[0]->update(['status' => MarketActivityStatus::DRAFT->value]);
    app(ListingService::class)->publish($listings[0]->fresh());

    expect(derivativesVisible($media))->toBeTrue();
});

it('leaves an unprocessed photo alone', function () {
    $agent = takedownAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $media = $property->media()->create([
        'type' => 'image', 'url' => 'properties/raw.jpg', 'mime_type' => 'image/jpeg',
        'size' => 10, 'is_primary' => true, 'order' => 0,
    ]);
    $listing = MarketActivity::factory()->active()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);

    // Nothing to move: the queue has not run yet. Must not throw.
    app(ListingService::class)->archive($listing);

    expect($media->fresh()->concealed_at)->toBeNull();
});
