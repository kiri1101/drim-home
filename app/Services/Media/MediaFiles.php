<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Media;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

class MediaFiles
{
    public const CONCEALED_PREFIX = 'concealed/';

    private const PREVIEW_WIDTH = 800;

    public function variantPaths(Media $media): array
    {
        $paths = [];

        foreach ((array) config('media.widths') as $width) {
            foreach ((array) config('media.formats') as $format) {
                $paths[] = MediaPipeline::variantPath($media, (int) $width, (string) $format);
            }
        }

        return $paths;
    }

    public function preview(Media $media): ?array
    {
        $widths = $media->fittingWidths();

        if ($widths === []) {
            return null;
        }

        $width = in_array(self::PREVIEW_WIDTH, $widths, true) ? self::PREVIEW_WIDTH : max($widths);
        $path = MediaPipeline::variantPath($media, $width, 'webp');

        foreach ([[$this->derivatives(), $path], [$this->originals(), self::CONCEALED_PREFIX.$path]] as [$disk, $candidate]) {
            if ($disk->exists($candidate)) {
                return [$disk, $candidate];
            }
        }

        return null;
    }

    public function delete(Media $media): void
    {
        $this->remove($this->pathsByDisk($media));
    }

    public function pathsByDisk(Media $media): array
    {
        $upload = $media->url !== null && $media->url !== '' ? [$media->url] : [];
        $variants = $media->isPooled() ? [] : $this->variantPaths($media);
        $private = $media->isPooled() ? [] : [
            MediaPipeline::originalPath($media),
            ...array_map(fn (string $path): string => self::CONCEALED_PREFIX.$path, $variants),
        ];

        $paths = [];

        foreach (['derivatives' => $variants, 'uploads' => $upload, 'originals' => $private] as $kind => $files) {
            $disk = config("media.disks.{$kind}");
            $paths[$disk] = [...($paths[$disk] ?? []), ...$files];
        }

        return $paths;
    }

    public function remove(array $pathsByDisk): void
    {
        foreach ($pathsByDisk as $disk => $paths) {
            Storage::disk($disk)->delete($paths);
        }
    }

    public function derivatives(): Filesystem
    {
        return Storage::disk(config('media.disks.derivatives'));
    }

    public function originals(): Filesystem
    {
        return Storage::disk(config('media.disks.originals'));
    }
}
