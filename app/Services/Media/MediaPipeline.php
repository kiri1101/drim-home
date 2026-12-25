<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MediaType;
use App\Exceptions\Media\UnprocessableImageException;
use App\Models\Media;
use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class MediaPipeline
{
    public function __construct(
        private ImageProcessor $processor,
        private ExifReader $exif,
        private ImageSignature $signature,
    ) {}

    public function process(Media $media): void
    {
        if ($media->type !== MediaType::IMAGE) {
            return;
        }

        if ($media->isProcessed() && $this->hasUploadedCopy($media)) {
            $this->discardUploadedCopy($media);

            return;
        }

        $source = $this->localCopy($media);

        if ($source === null) {
            return;
        }

        try {
            $this->build($media, $source);
        } finally {
            File::delete($source);
        }

        $this->discardUploadedCopy($media);
    }

    private function build(Media $media, string $source): void
    {
        $dimensions = $this->processor->dimensions($source);
        $this->assertDecodable($dimensions);

        $attributes = [
            'width' => $dimensions['width'],
            'height' => $dimensions['height'],
            'processed_at' => now(),
            'processing_failed_at' => null,

            'perceptual_hash' => $this->signature->perceptualHash($source),
            'sharpness' => $this->signature->sharpness($source),
        ];

        if ($media->original_path === null) {
            $gps = $this->exif->read($source);

            $attributes['exif_lat'] = $gps['lat'];
            $attributes['exif_long'] = $gps['long'];
            $attributes['exif_captured_at'] = $gps['captured_at'];
        }

        $this->writeDerivatives(
            fn (int $width, string $format): string => self::variantPath($media, $width, $format),
            $source,
            $dimensions['width'],
            hidden: $media->concealed_at !== null,
        );
        $attributes['original_path'] = $this->archiveOriginal($media, $source);

        $media->forceFill($attributes)->save();
    }

    public static function variantPath(Media $media, int $width, string $format): string
    {
        return $media->isPooled()
            ? self::poolVariantPath((string) $media->pool_key, $width, $format)
            : "m/{$media->uuid}/{$width}.{$format}";
    }

    public static function poolVariantPath(string $poolKey, int $width, string $format): string
    {
        return "demo/{$poolKey}/{$width}.{$format}";
    }

    public static function originalPath(Media $media): string
    {
        return "originals/{$media->uuid}.jpg";
    }

    private function assertDecodable(array $dimensions): void
    {
        $pixels = $dimensions['width'] * $dimensions['height'];
        $max = (int) config('media.max_source_pixels');

        if ($max > 0 && $pixels > $max) {
            throw UnprocessableImageException::tooManyPixels($pixels, $max);
        }
    }

    private function writeDerivatives(Closure $pathFor, string $source, int $sourceWidth, bool $skipExisting = false, bool $hidden = false): int
    {
        $disk = Storage::disk(config($hidden ? 'media.disks.originals' : 'media.disks.derivatives'));
        $prefix = $hidden ? MediaFiles::CONCEALED_PREFIX : '';
        $quality = (array) config('media.quality');
        $smallest = min((array) config('media.widths'));
        $written = 0;

        foreach ((array) config('media.widths') as $width) {
            if ($sourceWidth < $width && $width !== $smallest) {
                continue;
            }

            foreach ((array) config('media.formats') as $format) {
                $path = $prefix.$pathFor((int) $width, (string) $format);

                if ($skipExisting && $disk->exists($path)) {
                    continue;
                }

                $disk->put($path, $this->processor->encode($source, min($width, $sourceWidth), $format, (int) ($quality[$format] ?? 82)));
                $written++;
            }
        }

        return $written;
    }

    public function buildPoolVariants(string $poolKey, string $source): int
    {
        return $this->writeDerivatives(
            fn (int $width, string $format): string => self::poolVariantPath($poolKey, $width, $format),
            $source,
            $this->processor->dimensions($source)['width'],
            skipExisting: true,
        );
    }

    private function archiveOriginal(Media $media, string $source): string
    {
        $disk = Storage::disk(config('media.disks.originals'));
        $path = self::originalPath($media);

        $disk->put($path, $this->processor->stripMetadata($source, 92));

        return $path;
    }

    private function discardUploadedCopy(Media $media): void
    {
        if ($this->hasUploadedCopy($media)) {
            Storage::disk(config('media.disks.uploads'))->delete($media->url);
        }
    }

    private function hasUploadedCopy(Media $media): bool
    {
        return $media->url !== '' && Storage::disk(config('media.disks.uploads'))->exists($media->url);
    }

    private function localCopy(Media $media): ?string
    {
        $originals = Storage::disk(config('media.disks.originals'));

        if ($media->original_path !== null && $originals->exists($media->original_path)) {
            return $this->copyToServer($originals, $media->original_path);
        }

        $uploads = Storage::disk(config('media.disks.uploads'));

        return $uploads->exists($media->url) ? $this->copyToServer($uploads, $media->url) : null;
    }

    private function discardAbandonedCopies(): void
    {
        $oldest = now()->subSeconds((int) config('media.jobs.lock_seconds'))->timestamp;

        foreach (File::glob(sys_get_temp_dir().'/media-*') as $copy) {
            if ((int) @filemtime($copy) < $oldest) {
                File::delete($copy);
            }
        }
    }

    private function copyToServer(Filesystem $disk, string $path): string
    {
        $this->discardAbandonedCopies();

        $stream = $disk->readStream($path);
        $copy = (string) tempnam(sys_get_temp_dir(), 'media-');

        try {
            if ($stream === null || file_put_contents($copy, $stream) !== $disk->size($path)) {
                throw new RuntimeException("Could not copy {$path} to the server.");
            }
        } catch (Throwable $failure) {
            File::delete($copy);

            throw $failure;
        }

        return $copy;
    }
}
