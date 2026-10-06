<?php

declare(strict_types=1);

use App\Http\Resources\V1\MediaResource;
use App\Models\Media;
use App\Models\Property;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Serialize a media row the way every endpoint does.
 *
 * @return array<string, mixed>
 */
function serializeMedia(Media $media): array
{
    return (new MediaResource($media))->resolve();
}

it('emits url null for a processed image, whose upload copy is deleted', function () {
    $media = Media::factory()->forProperty(Property::factory()->create())->create([
        'url' => 'properties/1/hero.jpg',
        'processed_at' => now(),
        'width' => 1600,
        'height' => 1000,
    ]);

    $payload = serializeMedia($media);

    expect($payload)->toHaveKey('url')
        ->and($payload['url'])->toBeNull()
        ->and($payload['variants'])->not->toBeEmpty();
});

it('keeps the url of an image still waiting for the queue', function () {
    $media = Media::factory()->forProperty(Property::factory()->create())->create([
        'url' => 'properties/1/pending.jpg',
        'processed_at' => null,
        'width' => 1600,
        'height' => 1000,
    ]);

    $payload = serializeMedia($media);

    expect($payload['url'])->toBe('properties/1/pending.jpg')
        ->and($payload['variants'])->toBe([]);
});

it('keeps the url of a video, which is never processed', function () {
    $media = Media::factory()->forProperty(Property::factory()->create())->video()->create([
        'url' => 'properties/1/tour.mp4',
    ]);

    expect(serializeMedia($media)['url'])->toBe('properties/1/tour.mp4');
});
