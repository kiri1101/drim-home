<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Jobs\ProcessMediaUpload;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\ListingService;
use App\Services\Media\MediaFiles;
use App\Services\Media\MediaPipeline;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
});

function ownPhotosAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

function ownPhotosProperty(User $agent): Property
{
    return Property::factory()->create(['owner_id' => $agent->id]);
}

function storedPhoto(Property $property): Media
{
    $photo = Media::factory()->processed()->forProperty($property)->create(['url' => 'properties/x/raw.jpg']);
    $photo->forceFill(['original_path' => "originals/{$photo->uuid}.jpg"])->save();
    Storage::disk('local')->put($photo->original_path, 'original');

    foreach ([400, 800, 1600] as $width) {
        foreach (['webp', 'jpg'] as $format) {
            Storage::disk('public')->put(MediaPipeline::variantPath($photo, $width, $format), "{$width}.{$format}");
        }
    }

    return $photo;
}

it('tells the owner what is wrong with each photo', function (): void {
    $agent = ownPhotosAgent();
    $property = ownPhotosProperty($agent);
    $good = Media::factory()->processed(['perceptual_hash' => 'ffffffff00000000'])->forProperty($property)->create(['order' => 0]);
    $small = Media::factory()->processed(['width' => 799, 'height' => 600])->forProperty($property)->create(['order' => 1]);
    $blurred = Media::factory()->processed(['sharpness' => 1.0])->forProperty($property)->create(['order' => 2]);
    $copy = Media::factory()->processed(['perceptual_hash' => 'ffffffff00000001'])->forProperty($property)->create(['order' => 3]);
    $waiting = Media::factory()->forProperty($property)->create(['order' => 4]);
    $broken = Media::factory()->forProperty($property)->create(['order' => 5]);
    $broken->forceFill(['processing_failed_at' => now()])->save();

    $this->actingAs($agent)->getJson("/api/v1/properties/{$property->uuid}/media")
        ->assertOk()
        ->assertJsonPath('data.*.id', [$good->uuid, $small->uuid, $blurred->uuid, $copy->uuid, $waiting->uuid, $broken->uuid])
        ->assertJsonPath('data.*.problem', [null, 'too_small', 'too_blurred', 'duplicate', 'processing', 'unreadable'])
        ->assertJsonPath('data.*.duplicate_of', [null, null, null, $good->uuid, null, null])
        ->assertJsonPath('meta', ['required' => 3, 'current' => 6, 'processing' => 1, 'to_fix' => 4]);
});

it('keeps the photo list and the preview private to the owner', function (): void {
    $photo = storedPhoto(ownPhotosProperty(ownPhotosAgent()));
    $stranger = ownPhotosAgent();

    $this->actingAs($stranger)->getJson("/api/v1/properties/{$photo->mediable->uuid}/media")->assertForbidden();
    $this->actingAs($stranger)->get("/api/v1/media/{$photo->uuid}/preview")->assertForbidden();
});

it('shows the owner a photo that archiving has hidden from everyone else', function (): void {
    $agent = ownPhotosAgent();
    $property = ownPhotosProperty($agent);
    $photo = storedPhoto($property);
    $listing = MarketActivity::factory()->create([
        'user_id' => $agent->id, 'property_id' => $property->id, 'status' => MarketActivityStatus::ACTIVE,
    ]);

    app(ListingService::class)->archive($listing);

    Storage::disk('public')->assertMissing(MediaPipeline::variantPath($photo, 800, 'webp'));
    $response = $this->actingAs($agent)->get("/api/v1/media/{$photo->uuid}/preview")->assertOk();

    expect($response->streamedContent())->toBe('800.webp')
        ->and($response->headers->get('Cache-Control'))->toContain('private');
});

it('limits previews on their own, so a page of thumbnails does not use up the ordinary limit', function (): void {
    config(['throttle.api_per_minute' => 1, 'throttle.own_media_per_minute' => 2]);

    $agent = ownPhotosAgent();
    $photo = storedPhoto(ownPhotosProperty($agent));
    $preview = fn () => $this->actingAs($agent)->get("/api/v1/media/{$photo->uuid}/preview");

    $preview()->assertOk();
    $preview()->assertOk();
    $preview()->assertTooManyRequests();
    $this->actingAs($agent)->getJson('/api/v1/my-listings')->assertOk();
});

it('has no preview while a photo is being prepared', function (): void {
    $agent = ownPhotosAgent();
    $photo = Media::factory()->forProperty(ownPhotosProperty($agent))->create();

    $this->actingAs($agent)->get("/api/v1/media/{$photo->uuid}/preview")->assertNotFound();
});

it('deletes every stored copy of a deleted photo', function (bool $hidden): void {
    $agent = ownPhotosAgent();
    $property = ownPhotosProperty($agent);
    $photo = storedPhoto($property);
    $other = storedPhoto($property);

    if ($hidden) {
        app(ListingService::class)->archive(MarketActivity::factory()->create([
            'user_id' => $agent->id, 'property_id' => $property->id, 'status' => MarketActivityStatus::ACTIVE,
        ]));
    }

    $this->actingAs($agent)->deleteJson("/api/v1/media/{$photo->uuid}")->assertNoContent();

    $left = [...Storage::disk('public')->allFiles(), ...Storage::disk('local')->allFiles()];

    expect(collect($left)->filter(fn (string $path): bool => str_contains($path, $photo->uuid))->all())->toBe([])
        ->and(collect($left)->filter(fn (string $path): bool => str_contains($path, $other->uuid)))->toHaveCount(7);
})->with(['visible' => false, 'hidden by archiving' => true]);

it('never deletes the shared files of a demo photo', function (): void {
    $agent = ownPhotosAgent();
    $photo = Media::factory()->processed()->forProperty(ownPhotosProperty($agent))->create();
    $photo->forceFill(['pool_key' => 'living-01'])->save();
    Storage::disk('public')->put('demo/living-01/800.webp', 'shared');

    $this->actingAs($agent)->deleteJson("/api/v1/media/{$photo->uuid}")->assertNoContent();

    Storage::disk('public')->assertExists('demo/living-01/800.webp');
});

it('leaves no files behind when the photo is deleted while it is being prepared', function (): void {
    $file = UploadedFile::fake()->image('room.jpg', 1000, 800);
    $photo = Media::factory()->forProperty(ownPhotosProperty(ownPhotosAgent()))
        ->create(['url' => $file->store('properties/x', 'public')]);
    Media::query()->whereKey($photo->id)->delete();

    (new ProcessMediaUpload($photo))->handle(app(MediaPipeline::class), app(MediaFiles::class));

    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('marks a photo that cannot be read, and clears the mark when it can', function (): void {
    $photo = Media::factory()->forProperty(ownPhotosProperty(ownPhotosAgent()))->create(['url' => 'properties/x/bad.jpg']);
    Storage::disk('public')->put('properties/x/bad.jpg', 'not an image');

    ProcessMediaUpload::dispatchSync($photo);
    expect($photo->fresh()->processing_failed_at)->not->toBeNull();

    Storage::disk('public')->put('properties/x/bad.jpg', UploadedFile::fake()->image('ok.jpg', 1000, 800)->getContent());
    ProcessMediaUpload::dispatchSync($photo->fresh());

    expect($photo->fresh()->processing_failed_at)->toBeNull()
        ->and($photo->fresh()->processed_at)->not->toBeNull();
});

it('marks a photo whose uploaded file has disappeared', function (): void {
    $photo = Media::factory()->forProperty(ownPhotosProperty(ownPhotosAgent()))->create(['url' => 'properties/x/gone.jpg']);

    ProcessMediaUpload::dispatchSync($photo);

    expect($photo->fresh()->processing_failed_at)->not->toBeNull();
});
