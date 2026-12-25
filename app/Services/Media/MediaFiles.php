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
        if ($media->url !== null && $media->url !== '') {
            Storage::disk(config('media.disks.uploads'))->delete($media->url);
        }

        if ($media->isPooled()) {
            return;
        }

        $paths = $this->variantPaths($media);

        $this->derivatives()->delete($paths);
        $this->originals()->delete([
            MediaPipeline::originalPath($media),
            ...array_map(fn (string $path): string => self::CONCEALED_PREFIX.$path, $paths),
        ]);
    }

    private function derivatives(): Filesystem
    {
        return Storage::disk(config('media.disks.derivatives'));
    }

    private function originals(): Filesystem
    {
        return Storage::disk(config('media.disks.originals'));
    }
}
