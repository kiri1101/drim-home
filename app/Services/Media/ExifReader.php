<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Support\Carbon;
use Throwable;

class ExifReader
{
    public function capturedAt(string $path): ?Carbon
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;

        if ($exif === false) {
            return null;
        }

        foreach (['DateTimeOriginal', 'DateTimeDigitized', 'DateTime'] as $tag) {
            if (empty($exif[$tag])) {
                continue;
            }

            try {
                return Carbon::createFromFormat('Y:m:d H:i:s', (string) $exif[$tag], 'UTC');
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }
}
