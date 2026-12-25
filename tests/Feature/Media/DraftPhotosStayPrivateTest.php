<?php

declare(strict_types=1);

use App\Jobs\ProcessMediaUpload;
use App\Jobs\SettlePhotoFiles;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\ListingService;
use App\Services\Listing\MediaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    Storage::fake('local');
    config(['media.min_photos_to_publish' => 0, 'media.gates.enabled' => false]);

    $this->agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $this->property = Property::factory()->create(['owner_id' => $this->agent->id]);
    $this->listing = MarketActivity::factory()->draft()->create([
        'user_id' => $this->agent->id,
        'property_id' => $this->property->id,
    ]);
});

function uploadTo(Property $property, User $agent, UploadedFile ...$files): Media
{
    test()->actingAs($agent)
        ->postJson("/api/v1/properties/{$property->uuid}/media", ['files' => $files])
        ->assertCreated();

    return $property->media()->latest('id')->firstOrFail();
}

it('keeps the photos of a draft off the public disk, and still shows them to their owner', function (): void {
    $photo = uploadTo($this->property, $this->agent, UploadedFile::fake()->image('salon.jpg', 1600, 1200));

    expect($photo->isProcessed())->toBeTrue()
        ->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(Storage::disk('local')->allFiles("concealed/m/{$photo->uuid}"))->not->toBe([]);

    $this->actingAs($this->agent)->get("/api/v1/media/{$photo->uuid}/preview")->assertOk();
});

it('makes the photos public when the draft goes live', function (): void {
    $photo = uploadTo($this->property, $this->agent, UploadedFile::fake()->image('salon.jpg', 1600, 1200));

    app(ListingService::class)->publish($this->listing->fresh());

    expect(Storage::disk('public')->allFiles("m/{$photo->uuid}"))->not->toBe([])
        ->and(Storage::disk('local')->allFiles("concealed/m/{$photo->uuid}"))->toBe([]);

    $this->getJson("/api/v1/listings/{$this->listing->uuid}")
        ->assertOk()
        ->assertJsonPath('data.property.media.0.id', $photo->uuid);
});

it('tells visitors how many photos are still on their way', function (): void {
    $photo = uploadTo($this->property, $this->agent, UploadedFile::fake()->image('salon.jpg', 1600, 1200), UploadedFile::fake()->image('cuisine.jpg', 1600, 1200));
    Queue::fake();
    app(ListingService::class)->publish($this->listing->fresh());

    $pending = fn (): array => [
        $this->getJson('/api/v1/listings')->json('data.0.property.media_pending_count'),
        $this->getJson("/api/v1/listings/{$this->listing->uuid}")->json('data.property.media_pending_count'),
    ];

    expect($pending())->toBe([2, 2]);

    app()->call([new SettlePhotoFiles($photo->fresh()), 'handle']);

    expect($pending())->toBe([1, 1]);

    $this->property->media()->whereNotNull('files_pending_since')->firstOrFail()->forceFill(['files_pending_since' => null])->save();

    expect($pending())->toBe([0, 0]);
});

it('keeps a new profile picture public', function (): void {
    $avatar = app(MediaService::class)->replaceAvatar($this->agent->profile, UploadedFile::fake()->image('moi.jpg', 600, 600))->fresh();

    expect($avatar->variantUrls())->not->toBe([])
        ->and(Storage::disk('public')->allFiles("m/{$avatar->uuid}"))->not->toBe([]);
});

it('does not hide a video, which publishing never brings back', function (): void {
    Queue::fake();
    $video = uploadTo($this->property, $this->agent, UploadedFile::fake()->create('visite.mp4', 100, 'video/mp4'));

    expect($video->concealed_at)->toBeNull();
    Queue::assertNotPushed(ProcessMediaUpload::class);
});
