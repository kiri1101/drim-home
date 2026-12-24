<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\Property;
use App\Services\Listing\MediaService;
use App\Services\Media\MediaPipeline;
use App\Services\Media\MediaVisibilityService;
use Database\Seeders\Support\DemoPhotoPool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

function pooledKitchenPhoto(): Media
{
    $media = Media::factory()->create([
        'mediable_type' => Property::class,
        'mediable_id' => Property::factory()->create()->id,
        'pool_key' => 'kitchen-01',
        'processed_at' => now(),
        'width' => 1600,
        'height' => 1067,
    ]);

    foreach (config('media.widths') as $width) {
        foreach (config('media.formats') as $format) {
            Storage::disk('public')->put(MediaPipeline::poolVariantPath('kitchen-01', (int) $width, (string) $format), 'shared bytes');
        }
    }

    return $media;
}

function kitchenPoolFiles(): array
{
    return Storage::disk('public')->allFiles('demo/kitchen-01');
}

it('serves a pooled row from the pool, and every other row from its own files', function (): void {
    $pooled = pooledKitchenPhoto();
    $own = Media::factory()->create(['processed_at' => now(), 'width' => 1600, 'height' => 1200]);

    expect($pooled->isPooled())->toBeTrue()
        ->and($own->isPooled())->toBeFalse()
        ->and(MediaPipeline::variantPath($pooled, 800, 'webp'))->toBe('demo/kitchen-01/800.webp')
        ->and(MediaPipeline::variantPath($own, 800, 'webp'))->toBe("m/{$own->uuid}/800.webp")
        ->and($pooled->variantUrls()['800.webp'])->toEndWith('/storage/demo/kitchen-01/800.webp');
});

it('conceals a pooled row by its flag alone, leaving the shared files in place', function (): void {
    $media = pooledKitchenPhoto();

    app(MediaVisibilityService::class)->syncForProperty($media->mediable);

    expect($media->fresh()->concealed_at)->not->toBeNull()
        ->and($media->fresh()->variantUrls())->toBe([])
        ->and(kitchenPoolFiles())->toHaveCount(6)
        ->and(Storage::disk('local')->allFiles('concealed'))->toBe([]);
});

it('never deletes the pool through one deleted row', function (): void {
    $media = pooledKitchenPhoto();

    app(MediaService::class)->delete($media);

    expect(Media::query()->whereKey($media->id)->exists())->toBeFalse()
        ->and(kitchenPoolFiles())->toHaveCount(6);
});

it('builds every pool photo\'s variants on the public disk, once', function (): void {
    fakeImageProcessor();

    $this->artisan('demo:photos')->assertSuccessful();

    foreach (DemoPhotoPool::photos() as $key => $photo) {
        foreach (config('media.widths') as $width) {
            $expected = $width <= $photo['width'] || $width === min(config('media.widths'));

            expect(Storage::disk('public')->exists("demo/{$key}/{$width}.webp"))->toBe($expected, "{$key} at {$width}");
        }
    }

    $this->artisan('demo:photos')->expectsOutputToContain('0 files written')->assertSuccessful();
});

it('refuses to build the pool in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('demo:photos')->expectsOutputToContain('must never run in production')->assertFailed();

    expect(Storage::disk('public')->allFiles('demo'))->toBe([]);
});

it('picks the same photo for the same slot, from the category the caption names', function (): void {
    $kitchen = DemoPhotoPool::pick('Apartment', 'Cuisine', 12, 2);
    $facade = DemoPhotoPool::pick('House', 'Façade', 12, 0);
    $plot = DemoPhotoPool::pick('Land', 'Vue 1', 12, 0);

    expect($kitchen)->toBe(DemoPhotoPool::pick('Apartment', 'Cuisine', 12, 2))
        ->and(DemoPhotoPool::photos()[$kitchen['key']]['category'])->toBe('kitchen')
        ->and(DemoPhotoPool::photos()[$facade['key']]['category'])->toBe('exterior-house')
        ->and(DemoPhotoPool::photos()[$plot['key']]['category'])->toBe('land')
        ->and($kitchen['width'])->toBe(DemoPhotoPool::photos()[$kitchen['key']]['width']);
});
