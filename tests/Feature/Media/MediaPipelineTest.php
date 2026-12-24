<?php

declare(strict_types=1);

use App\Exceptions\Media\UnprocessableImageException;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\MediaService;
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

it('generates every width in every configured format', function () {
    $property = agentProperty();
    $media = app(MediaService::class)
        ->uploadForProperty($property, [jpegWithExif(2400, 1800)])[0];

    process($media);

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

    Storage::disk('public')->assertExists("m/{$media->uuid}/400.webp");
    Storage::disk('public')->assertMissing("m/{$media->uuid}/800.webp");
    Storage::disk('public')->assertMissing("m/{$media->uuid}/1600.webp");
});

it('still serves a source narrower than every rung, at its own size', function () {
    $media = app(MediaService::class)
        ->uploadForProperty(agentProperty(), [jpegWithExif(300, 200)])[0];

    process($media);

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
    Storage::disk('public')->assertMissing($uploadedPath);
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

    $first = process($media);
    $firstBytes = Storage::disk('public')->get("m/{$media->uuid}/400.webp");

    app(MediaPipeline::class)->process($first);

    expect(Storage::disk('public')->get("m/{$media->uuid}/400.webp"))->toBe($firstBytes)
        ->and($first->fresh()->original_path)->toBe($first->original_path);
});
