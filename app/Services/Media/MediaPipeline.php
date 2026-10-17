<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MediaType;
use App\Exceptions\Media\UnprocessableImageException;
use App\Models\Media;
use Closure;
use Illuminate\Support\Facades\Storage;

/**
 * Turns an uploaded image into the set of files the product actually serves.
 *
 * Three things happen here, and the order between the first two is the whole
 * point of #114: **GPS is extracted before anything re-encodes the file.** Once
 * a derivative is written the metadata is gone, and gone irreversibly — so the
 * read has to come first or the signal is lost along with the risk.
 *
 * Variants are addressed by convention, `m/{uuid}/{width}.{ext}`, rather than
 * recorded per row. Adding a width to the ladder then needs no schema change and
 * no backfill, and a take-down (#113) is a single prefix operation rather than a
 * walk over stored paths.
 */
class MediaPipeline
{
    public function __construct(
        private ImageProcessor $processor,
        private ExifReader $exif,
        private ImageSignature $signature,
    ) {}

    /**
     * Idempotent: re-running produces byte-identical derivatives and leaves the
     * original where it already is. That matters because the reprocess sweep and
     * a retried job can both land on the same row.
     *
     * @throws UnprocessableImageException
     */
    public function process(Media $media): void
    {
        if ($media->type !== MediaType::IMAGE) {
            return;
        }

        $source = $this->sourcePath($media);

        if ($source === null) {
            return;
        }

        $dimensions = $this->processor->dimensions($source);
        $this->assertDecodable($dimensions);

        /*
         * EXIF is readable exactly once, on the first pass, from the raw upload.
         * Every later source is a file this pipeline already stripped — so a
         * reprocess that re-read it would find nothing and overwrite the stored
         * coordinates with null, silently erasing the signal it was built to
         * capture. The archived original existing *is* the marker that the read
         * has already happened.
         */
        $attributes = [
            'width' => $dimensions['width'],
            'height' => $dimensions['height'],
            'processed_at' => now(),

            /*
             * Computed here, enforced at publish. Both need a decode, and the
             * decode is the work this job exists to keep off the request.
             * Recomputed on every pass: unlike EXIF they are derived from pixels,
             * which survive the round trip.
             */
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
        );
        $attributes['original_path'] = $this->archiveOriginal($media, $source);

        $media->forceFill($attributes)->save();

        $this->discardUploadedCopy($media);
    }

    /**
     * The public URL of one variant. Convention, not lookup.
     *
     * A pooled demo row points at the shared pool's files (`demo:photos`); every
     * other row at its own.
     */
    public static function variantPath(Media $media, int $width, string $format): string
    {
        return $media->isPooled()
            ? self::poolVariantPath((string) $media->pool_key, $width, $format)
            : "m/{$media->uuid}/{$width}.{$format}";
    }

    /**
     * Where one variant of a demo pool photo lives (Phase C1).
     */
    public static function poolVariantPath(string $poolKey, int $width, string $format): string
    {
        return "demo/{$poolKey}/{$width}.{$format}";
    }

    /**
     * @param  array{width: int, height: int}  $dimensions
     */
    private function assertDecodable(array $dimensions): void
    {
        $pixels = $dimensions['width'] * $dimensions['height'];
        $max = (int) config('media.max_source_pixels');

        // Checked before decoding: a file that is small on disk can be enormous
        // in memory, and the guard is worthless if it runs after the allocation.
        if ($max > 0 && $pixels > $max) {
            throw UnprocessableImageException::tooManyPixels($pixels, $max);
        }
    }

    /**
     * Encode the ladder: every configured width the source reaches, in every
     * format, and the smallest rung at the source's own width when the source
     * is narrower than all of them.
     *
     * @param  Closure(int, string): string  $pathFor  where a width and format are stored
     * @param  bool  $skipExisting  keep variants already on the disk (the demo pool)
     * @return int how many files were written
     */
    private function writeDerivatives(Closure $pathFor, string $source, int $sourceWidth, bool $skipExisting = false): int
    {
        $disk = Storage::disk(config('media.disks.derivatives'));
        $quality = (array) config('media.quality');
        $smallest = min((array) config('media.widths'));
        $written = 0;

        foreach ((array) config('media.widths') as $width) {
            // Skip rungs above the source rather than upscaling into them: a
            // 500px photo has no 1600px version worth serving, and writing one
            // costs storage to deliver a worse image. A source narrower than
            // every rung would otherwise produce nothing at all, so the
            // smallest rung is written at the source's own size.
            if ($sourceWidth < $width && $width !== $smallest) {
                continue;
            }

            foreach ((array) config('media.formats') as $format) {
                $path = $pathFor((int) $width, (string) $format);

                if ($skipExisting && $disk->exists($path)) {
                    continue;
                }

                $disk->put($path, $this->processor->encode($source, min($width, $sourceWidth), $format, (int) ($quality[$format] ?? 82)));
                $written++;
            }
        }

        return $written;
    }

    /**
     * Build one demo pool photo's variants (`demo:photos`, dev only), with the
     * same ladder and encoder an upload gets, so demo pages look like
     * production. Variants already on the disk are kept, so a restored CI
     * cache costs nothing.
     *
     * @return int how many files were written
     */
    public function buildPoolVariants(string $poolKey, string $source): int
    {
        return $this->writeDerivatives(
            fn (int $width, string $format): string => self::poolVariantPath($poolKey, $width, $format),
            $source,
            $this->processor->dimensions($source)['width'],
            skipExisting: true,
        );
    }

    /**
     * Keep a metadata-free full-size copy on the private disk, so the ladder can
     * change later without asking agents to re-upload.
     */
    private function archiveOriginal(Media $media, string $source): string
    {
        $disk = Storage::disk(config('media.disks.originals'));
        $path = "originals/{$media->uuid}.jpg";

        $disk->put($path, $this->processor->stripMetadata($source, 92));

        return $path;
    }

    /**
     * Remove the raw upload from the public disk once the archive exists.
     *
     * This is the moment the EXIF leak actually closes: until now the untouched
     * file with its coordinates was sitting on a web-reachable disk.
     */
    private function discardUploadedCopy(Media $media): void
    {
        $disk = Storage::disk(config('media.disks.derivatives'));

        if ($media->url !== '' && $disk->exists($media->url)) {
            $disk->delete($media->url);
        }
    }

    /**
     * An absolute path the image engine can read.
     *
     * Prefers the archived original so a reprocess does not depend on the
     * upload still being there; falls back to the upload on first run.
     */
    private function sourcePath(Media $media): ?string
    {
        $originals = Storage::disk(config('media.disks.originals'));

        if ($media->original_path !== null && $originals->exists($media->original_path)) {
            return $originals->path($media->original_path);
        }

        $uploads = Storage::disk(config('media.disks.derivatives'));

        return $uploads->exists($media->url) ? $uploads->path($media->url) : null;
    }
}
