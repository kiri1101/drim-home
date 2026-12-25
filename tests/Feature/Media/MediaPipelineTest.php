<?php

declare(strict_types=1);

use App\Exceptions\Media\UnprocessableImageException;
use App\Jobs\ProcessMediaUpload;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\ListingService;
use App\Services\Listing\MediaService;
use App\Services\Media\MediaFiles;
use App\Services\Media\MediaPipeline;
use App\Services\Media\MediaVisibilityService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToWriteFile;
use Tests\Support\InMemoryBucket;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
});

function jpegWithExif(int $w, int $h, ?array $gps = null): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'mp').'.jpg';

    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 90, 120, 150));
    imagejpeg($im, $path, 92);
    imagedestroy($im);

    if ($gps !== null) {
        file_put_contents($path, exifJpegWithGps(file_get_contents($path), $gps[0], $gps[1]));
    }

    return new UploadedFile($path, 'room.jpg', 'image/jpeg', null, true);
}

function exifJpegWithGps(string $jpeg, float $lat, float $long): string
{
    $rational = function (float $deg): string {
        $d = (int) floor(abs($deg));
        $m = (int) floor((abs($deg) - $d) * 60);
        $s = (int) round(((abs($deg) - $d) * 60 - $m) * 60 * 100);

        return pack('NNNNNN', $d, 1, $m, 1, $s, 100);
    };

    $latRef = $lat >= 0 ? 'N' : 'S';
    $longRef = $long >= 0 ? 'E' : 'W';

    $gpsIfdOffset = 26;
    $latOffset = $gpsIfdOffset + 54;
    $longOffset = $latOffset + 24;

    $gpsIfd = pack('n', 4)
        .pack('nnNa4', 0x0001, 2, 2, $latRef."\0")
        .pack('nnNN', 0x0002, 5, 3, $latOffset)
        .pack('nnNa4', 0x0003, 2, 2, $longRef."\0")
        .pack('nnNN', 0x0004, 5, 3, $longOffset)
        .pack('N', 0)
        .$rational($lat)
        .$rational($long);

    $ifd0 = pack('n', 1)
        .pack('nnNN', 0x8825, 4, 1, $gpsIfdOffset)
        .pack('N', 0);

    $tiff = "MM\0\x2a".pack('N', 8).$ifd0.$gpsIfd;
    $app1 = "Exif\0\0".$tiff;
    $segment = "\xFF\xE1".pack('n', strlen($app1) + 2).$app1;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}

function agentProperty(): Property
{
    return Property::factory()->create([
        'owner_id' => User::factory()->withRole('agent')->publishingEnabled()->create()->id,
    ]);
}

function process(Media $media): Media
{
    app(MediaPipeline::class)->process($media->fresh());

    return $media->fresh();
}

function goLive(Media $media): MarketActivity
{
    $property = Property::query()->findOrFail($media->mediable_id);
    $listing = $property->marketActivities()->save(
        MarketActivity::factory()->make(['user_id' => $property->owner_id, 'status' => 'active']),
    );

    app(MediaVisibilityService::class)->syncForProperty($property);
    app(MediaVisibilityService::class)->settle($media->fresh());

    return $listing;
}

it('generates every width in every configured format', function () {
    $property = agentProperty();
    $media = app(MediaService::class)
        ->uploadForProperty($property, [jpegWithExif(2400, 1800)])[0];

    process($media);
    goLive($media);

    foreach (config('media.widths') as $width) {
        foreach (config('media.formats') as $format) {
            Storage::disk('public')->assertExists("m/{$media->uuid}/{$width}.{$format}");
        }
    }
});

it('records the source dimensions and marks the row processed', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900)])[0];

    $media = process($media);

    expect($media->width)->toBe(1200)
        ->and($media->height)->toBe(900)
        ->and($media->processed_at)->not->toBeNull();
});

it('never upscales an original smaller than a ladder rung', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(500, 400)])[0];

    process($media);
    goLive($media);

    Storage::disk('public')->assertExists("m/{$media->uuid}/400.webp");
    Storage::disk('public')->assertMissing("m/{$media->uuid}/800.webp");
    Storage::disk('public')->assertMissing("m/{$media->uuid}/1600.webp");
});

it('still serves a source narrower than every rung, at its own size', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(300, 200)])[0];

    process($media);
    goLive($media);

    Storage::disk('public')->assertExists("m/{$media->uuid}/400.webp");
    Storage::disk('public')->assertMissing("m/{$media->uuid}/800.webp");

    expect(getimagesizefromstring(Storage::disk('public')->get("m/{$media->uuid}/400.jpg"))[0])->toBe(300);
});

it('lifts GPS out of EXIF before destroying it', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900, [4.0511, 9.7679])])[0];

    $media = process($media);

    expect((float) $media->exif_lat)->toBeGreaterThan(4.04)
        ->and((float) $media->exif_lat)->toBeLessThan(4.06)
        ->and((float) $media->exif_long)->toBeGreaterThan(9.75)
        ->and((float) $media->exif_long)->toBeLessThan(9.78);
});

it('leaves no GPS in any derivative served to renters', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900, [4.0511, 9.7679])])[0];

    process($media);
    goLive($media);

    $jpeg = Storage::disk('public')->get("m/{$media->uuid}/400.jpg");

    expect($jpeg)->not->toContain('Exif')
        ->and(@exif_read_data('data://image/jpeg;base64,'.base64_encode($jpeg)) ?: [])
        ->not->toHaveKey('GPSLatitude');
});

it('leaves no GPS in the archival original either', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900, [4.0511, 9.7679])])[0];

    $media = process($media);

    $original = Storage::disk('local')->get($media->original_path);

    expect(@exif_read_data('data://image/jpeg;base64,'.base64_encode($original)) ?: [])
        ->not->toHaveKey('GPSLatitude');
});

it('keeps the extracted GPS when the image is reprocessed', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900, [4.0511, 9.7679])])[0];

    $media = process($media);
    $extracted = (float) $media->exif_lat;

    app(MediaPipeline::class)->process($media->fresh());

    expect((float) $media->fresh()->exif_lat)->toBe($extracted)
        ->and($extracted)->toBeGreaterThan(4.04);
});

it('handles a photo with no GPS without inventing any', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900)])[0];

    $media = process($media);

    expect($media->exif_lat)->toBeNull()
        ->and($media->exif_long)->toBeNull()
        ->and($media->processed_at)->not->toBeNull();
});

it('moves the original onto the private disk and off the public one', function () {
    $property = agentProperty();
    $service = app(MediaService::class);
    $media = $service->uploadForProperty($property, [jpegWithExif(1200, 900)])[0];
    $uploadedPath = $media->url;

    $media = process($media);

    expect($media->original_path)->not->toBeNull();
    Storage::disk('local')->assertExists($media->original_path);
    Storage::disk('local')->assertMissing($uploadedPath);
});

it('rejects an image whose decoded size would exhaust memory', function () {
    config(['media.max_source_pixels' => 10_000]);

    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900)])[0];

    expect(fn () => app(MediaPipeline::class)->process($media->fresh()))
        ->toThrow(UnprocessableImageException::class);

    expect($media->fresh()->processed_at)->toBeNull();
});

it('leaves video alone', function () {
    $property = agentProperty();
    $video = UploadedFile::fake()->create('walkthrough.mp4', 512, 'video/mp4');
    $media = app(MediaService::class)->uploadForProperty($property, [$video])[0];

    $media = process($media);

    expect($media->type->value)->toBe('video')
        ->and($media->processed_at)->toBeNull()
        ->and($media->original_path)->toBeNull();
});

it('is idempotent — reprocessing does not duplicate or corrupt', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900)])[0];

    process($media);
    goLive($media);
    $first = $media->fresh();
    $firstBytes = Storage::disk('public')->get("m/{$media->uuid}/400.webp");

    app(MediaPipeline::class)->process($first);

    expect(Storage::disk('public')->get("m/{$media->uuid}/400.webp"))->toBe($firstBytes)
        ->and(Storage::disk('local')->allFiles('concealed'))->toBe([])
        ->and($first->fresh()->original_path)->toBe($first->original_path);
});

function mountBuckets(): array
{
    config([
        'media.disks.uploads' => 'r2_private',
        'media.disks.originals' => 'r2_private',
        'media.disks.derivatives' => 'r2_public',
    ]);

    return [InMemoryBucket::mount('r2_private'), InMemoryBucket::mount('r2_public')];
}

function temporaryMediaCopies(): array
{
    return glob(sys_get_temp_dir().'/media-*') ?: [];
}

it('keeps an untouched upload off the public disk until it is processed', function () {
    Queue::fake();

    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900, [4.0511, 9.7679])])[0];

    expect(Storage::disk('public')->allFiles())->toBe([]);
    Storage::disk('local')->assertExists($media->url);

    process($media);
    goLive($media);

    expect(Storage::disk('public')->allFiles("m/{$media->uuid}"))->toHaveCount(4)
        ->and(Storage::disk('local')->allFiles())->toBe([MediaPipeline::originalPath($media)]);
});

it('processes a photo whose files live in S3 buckets', function () {
    [$private, $public] = mountBuckets();
    Queue::fake();

    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900, [4.0511, 9.7679])])[0];

    expect($public->paths())->toBe([])
        ->and($private->paths())->toBe([$media->url])
        ->and($private->acls)->toBe([$media->url => 'private']);

    process($media);
    goLive($media);
    $media = $media->fresh();

    expect($media->isProcessed())->toBeTrue()
        ->and((float) $media->exif_lat)->toEqualWithDelta(4.0511, 0.001)
        ->and($private->paths())->toBe(["originals/{$media->uuid}.jpg"])
        ->and($public->paths())->toEqualCanonicalizing([
            "m/{$media->uuid}/400.webp", "m/{$media->uuid}/400.jpg",
            "m/{$media->uuid}/800.webp", "m/{$media->uuid}/800.jpg",
        ])
        ->and(getimagesizefromstring($public->objects["m/{$media->uuid}/800.jpg"])[0])->toBe(800)
        ->and(temporaryMediaCopies())->toBe([]);
});

it('hides, shows and deletes a photo across S3 buckets', function () {
    [$private, $public] = mountBuckets();
    $property = agentProperty();

    $media = app(MediaService::class)->uploadForProperty($property, [jpegWithExif(1200, 900)])[0]->fresh();
    $listing = goLive($media);
    $shown = $public->objects;
    expect($shown)->toHaveCount(4);

    $visibility = app(MediaVisibilityService::class);
    $listing->update(['status' => 'archived']);
    $visibility->syncForProperty($property->fresh());

    expect($public->paths())->toBe([])
        ->and($private->paths())->toHaveCount(5);

    $listing->update(['status' => 'active']);
    $visibility->syncForProperty($property->fresh());

    expect($public->objects)->toEqual($shown)
        ->and($private->paths())->toBe(["originals/{$media->uuid}.jpg"]);

    app(MediaFiles::class)->delete($media->fresh());

    expect($public->paths())->toBe([])
        ->and($private->paths())->toBe([]);
});

it('records no photo when the bucket refuses the upload', function () {
    [$private] = mountBuckets();
    $private->writesAllowed = 0;
    $property = agentProperty();

    expect(fn () => app(MediaService::class)->uploadForProperty($property, [jpegWithExif(1200, 900)]))
        ->toThrow(UnableToWriteFile::class);

    expect(Media::query()->count())->toBe(0);
});

it('takes back the first photos when a later one cannot be saved', function () {
    Queue::fake();
    [$private] = mountBuckets();
    $private->writesAllowed = 1;

    expect(fn () => app(MediaService::class)->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900), jpegWithExif(1200, 900)]))
        ->toThrow(UnableToWriteFile::class);

    expect(Media::query()->count())->toBe(0)
        ->and($private->paths())->toBe([]);
});

it('keeps a photo public when the bucket refuses its hidden copy', function () {
    [$private, $public] = mountBuckets();
    $property = agentProperty();
    $media = app(MediaService::class)->uploadForProperty($property, [jpegWithExif(1200, 900)])[0];
    goLive($media)->update(['status' => 'archived']);
    $private->writesAllowed = 0;

    expect(fn () => app(MediaVisibilityService::class)->syncForProperty($property->fresh()))
        ->toThrow(UnableToWriteFile::class);

    expect($public->paths())->toHaveCount(4)
        ->and($media->fresh()->files_pending_since)->not->toBeNull();
});

it('does not prepare a photo that arrives incomplete from the bucket', function () {
    Queue::fake();
    [$private, $public] = mountBuckets();
    $media = app(MediaService::class)->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900)])[0];
    $private->bytesSent = intdiv(strlen($private->objects[$media->url]), 2);

    expect(fn () => process($media))->toThrow(RuntimeException::class, 'Could not copy');

    expect($media->fresh()->isProcessed())->toBeFalse()
        ->and($private->paths())->toBe([$media->url])
        ->and($public->paths())->toBe([])
        ->and(temporaryMediaCopies())->toBe([]);
});

it('keeps a hidden photo hidden when its job runs again', function (bool $uploadLeft) {
    Queue::fake([ProcessMediaUpload::class]);
    [$private, $public] = mountBuckets();
    $property = agentProperty();
    $media = app(MediaService::class)->uploadForProperty($property, [jpegWithExif(1200, 900)])[0];
    $private->refusesDeletes = $uploadLeft;
    rescue(fn () => process($media), report: false);
    $private->refusesDeletes = false;
    $listing = goLive($media);
    expect($public->paths())->not->toBe([]);
    app(ListingService::class)->archive($listing);
    expect($public->paths())->toBe([])->and($media->fresh()->concealed_at)->not->toBeNull();

    process($media);

    expect($public->paths())->toBe([])
        ->and($private->paths())->toHaveCount(5)
        ->and($private->paths())->not->toContain($media->url);
})->with(['after a failed clean-up' => true, 'for new sizes' => false]);

it('writes nothing again when only the clean-up of the upload had failed', function () {
    Queue::fake();
    [$private, $public] = mountBuckets();
    $media = app(MediaService::class)->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900)])[0];
    $private->refusesDeletes = true;
    rescue(fn () => process($media), report: false);
    $private->refusesDeletes = false;
    goLive($media);
    $private->writesAllowed = $public->writesAllowed = 0;

    process($media);

    expect($private->paths())->toBe(["originals/{$media->uuid}.jpg"])
        ->and($public->paths())->toHaveCount(4);
});

it('keeps the files when the failure comes after the rows are saved', function () {
    Queue::fake();
    [$private] = mountBuckets();
    Media::created(fn () => DB::afterCommit(fn () => throw new RuntimeException('queue unreachable')));

    try {
        expect(fn () => app(MediaService::class)->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900)]))
            ->toThrow(RuntimeException::class, 'queue unreachable');
    } finally {
        Media::flushEventListeners();
        Media::clearBootedModels();
    }

    expect(Media::query()->count())->toBe(1)
        ->and($private->paths())->not->toBe([]);
});

it('removes a photo that was saved although the bucket never confirmed it', function () {
    [$private] = mountBuckets();
    $private->losesAnswers = true;

    expect(fn () => app(MediaService::class)->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900)]))
        ->toThrow(UnableToWriteFile::class);

    expect($private->paths())->toBe([]);
});

it('prepares the new avatar even when the old one cannot be deleted', function () {
    Queue::fake();
    [$private] = mountBuckets();
    $profile = User::factory()->create()->profile;
    $service = app(MediaService::class);
    $service->replaceAvatar($profile, jpegWithExif(600, 600));
    $private->refusesDeletes = true;

    rescue(fn () => $service->replaceAvatar($profile->fresh(), jpegWithExif(600, 600)), report: false);

    $current = $profile->fresh()->avatar_media_id;
    Queue::assertPushed(ProcessMediaUpload::class, fn (ProcessMediaUpload $job): bool => $job->media->id === $current);
    Queue::assertPushed(ProcessMediaUpload::class, 2);
});

it('leaves no avatar file behind when its row cannot be saved', function () {
    [$private] = mountBuckets();
    $profile = User::factory()->create()->profile;
    Media::creating(fn () => throw new RuntimeException('no row'));

    try {
        expect(fn () => app(MediaService::class)->replaceAvatar($profile, jpegWithExif(600, 600)))
            ->toThrow(RuntimeException::class, 'no row');
    } finally {
        Media::flushEventListeners();
        Media::clearBootedModels();
    }

    expect($private->paths())->toBe([]);
});

it('leaves no temporary copy behind when the bucket stops answering', function () {
    Queue::fake();
    [$private] = mountBuckets();
    $media = app(MediaService::class)->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900)])[0];
    $private->refusesDetailsAfterReading = true;

    expect(fn () => process($media))->toThrow(UnableToRetrieveMetadata::class);

    expect(temporaryMediaCopies())->toBe([]);
});

it('leaves no temporary copy behind when a photo cannot be read', function () {
    Queue::fake();
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(1200, 900, [4.0511, 9.7679])])[0];
    Storage::disk('local')->put($media->url, 'not an image');

    expect(fn () => process($media))->toThrow(UnprocessableImageException::class)
        ->and(temporaryMediaCopies())->toBe([]);
});
