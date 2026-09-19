<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/*
 * #131 (decision D5): a listing needs at least three photos to publish.
 *
 * In the weighted photo feed a listing with no photos is an empty tile, and a
 * rental decision needs more than one room. The minimum is admin-tunable
 * (`media.min_photos_to_publish`), and independent of the photo quality gates.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
});

/**
 * A draft listing whose property carries the given photos. The media factory's
 * default is an image the pipeline hasn't processed yet, which the quality
 * gates skip, so only the count is under test here.
 */
function minPhotosDraft(User $agent, int $images, int $videos = 0): MarketActivity
{
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    Media::factory()->count($images)->forProperty($property)->create();
    Media::factory()->count($videos)->video()->forProperty($property)->create();

    return MarketActivity::factory()->draft()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);
}

function minPhotosAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

function minPhotosPublish(User $agent, MarketActivity $listing): TestResponse
{
    return test()->actingAs($agent)->postJson("/api/v1/listings/{$listing->uuid}/publish");
}

it('refuses a listing with too few photos and says how many are missing', function () {
    $agent = minPhotosAgent();
    $listing = minPhotosDraft($agent, 2);

    minPhotosPublish($agent, $listing)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_TOO_FEW_PHOTOS')
        ->assertJsonPath('meta.required', 3)
        ->assertJsonPath('meta.current', 2);

    expect($listing->refresh()->status)->toBe(MarketActivityStatus::DRAFT);
});

it('publishes with exactly the minimum, counting photos the pipeline has not processed yet', function () {
    // Counting only processed photos would make a slow queue look like a
    // rejected listing, which the quality gates already refuse to do.
    $agent = minPhotosAgent();
    $listing = minPhotosDraft($agent, 3);

    minPhotosPublish($agent, $listing)->assertOk();

    expect($listing->refresh()->status)->toBe(MarketActivityStatus::ACTIVE);
});

it('does not count video toward the minimum', function () {
    $agent = minPhotosAgent();
    $listing = minPhotosDraft($agent, 2, videos: 1);

    minPhotosPublish($agent, $listing)
        ->assertUnprocessable()
        ->assertJsonPath('meta.current', 2);
});

it('counts photos on the listing as well as on its property', function () {
    $agent = minPhotosAgent();
    $listing = minPhotosDraft($agent, 2);
    Media::factory()->create(['mediable_type' => MarketActivity::class, 'mediable_id' => $listing->id]);

    minPhotosPublish($agent, $listing)->assertOk();
});

it('applies even with the photo quality gates switched off', function () {
    // The gates switch disables the quality heuristics; the minimum is a
    // product rule and stays on.
    config(['media.gates.enabled' => false]);
    $agent = minPhotosAgent();
    $listing = minPhotosDraft($agent, 2);

    minPhotosPublish($agent, $listing)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_TOO_FEW_PHOTOS');
});

it('follows the minimum an admin sets', function () {
    $admin = User::factory()->withRole('admin')->create();
    $this->actingAs($admin)
        ->patchJson('/api/v1/admin/settings/media.min_photos_to_publish', ['value' => 1])
        ->assertOk();

    $agent = minPhotosAgent();
    $listing = minPhotosDraft($agent, 1);

    minPhotosPublish($agent, $listing)->assertOk();
});
