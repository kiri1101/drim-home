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
use App\Services\Listing\MediaService;
use App\Services\Media\MediaPipeline;
use App\Services\Media\MediaVisibilityService;
use App\Services\Report\ReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
    Notification::fake();

    config(['media.min_photos_to_publish' => 0]);
});

function takedownAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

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

    [, $media] = propertyWithPhoto($agent, liveListings: 1);
    MarketActivity::factory()->active()->count(2)->create(['user_id' => $agent->id, 'property_id' => $property->id]);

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

it('keeps photos visible while another listing on the same property is still live', function () {
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent, liveListings: 2);

    app(ListingService::class)->archive($listings[0]);

    expect(derivativesVisible($media))->toBeTrue()
        ->and($media->fresh()->concealed_at)->toBeNull();

    app(ListingService::class)->archive($listings[1]);

    expect(derivativesVisible($media))->toBeFalse();
});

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

it('touches no file when the change to the database is rolled back', function () {
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent);
    $avatar = $agent->profile->media()->create(['type' => 'image', 'url' => 'avatars/a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'is_primary' => false, 'order' => 0]);
    Storage::disk('local')->put('avatars/a.jpg', 'bytes');

    rescue(fn () => DB::transaction(function () use ($listings, $avatar): void {
        app(ListingService::class)->archive($listings[0]);
        app(MediaService::class)->delete($avatar);

        throw new RuntimeException('rolled back');
    }), report: false);

    expect(derivativesVisible($media))->toBeTrue()
        ->and($media->fresh()->concealed_at)->toBeNull()
        ->and($media->fresh()->files_pending_since)->toBeNull()
        ->and(Media::query()->whereKey($avatar->id)->exists())->toBeTrue()
        ->and(Storage::disk('local')->exists('avatars/a.jpg'))->toBeTrue();
});

it('never loses a file when a local disk cannot save its hidden copy', function () {
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent);
    $path = MediaPipeline::variantPath($media, 400, 'webp');
    Storage::disk('local')->makeDirectory("concealed/{$path}");

    rescue(fn () => app(ListingService::class)->archive($listings[0]), report: false);

    expect(Storage::disk('public')->exists($path))->toBeTrue()
        ->and($media->fresh()->files_pending_since)->not->toBeNull();
});

it('restores the same bytes rather than re-encoding', function () {
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent);
    $before = Storage::disk('public')->get(MediaPipeline::variantPath($media, 400, 'webp'));

    app(ListingService::class)->archive($listings[0]);
    $listings[0]->update(['status' => MarketActivityStatus::DRAFT->value]);
    app(ListingService::class)->publish($listings[0]->fresh());

    expect(Storage::disk('public')->get(MediaPipeline::variantPath($media, 400, 'webp')))->toBe($before);
});

it('reports no variants for a concealed photo', function () {
    $agent = takedownAgent();
    [, $media, $listings] = propertyWithPhoto($agent);

    app(ListingService::class)->archive($listings[0]);

    expect($media->fresh()->variantUrls())->toBe([]);
});

it('is idempotent — concealing twice does not lose the files', function () {
    $agent = takedownAgent();
    [$property, $media, $listings] = propertyWithPhoto($agent);

    app(ListingService::class)->archive($listings[0]);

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

    app(ListingService::class)->archive($listing);

    expect($media->fresh()->concealed_at)->toBeNull();
});
