<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Support\Carbon;

class ExifReader
{
    public function read(string $path): array
    {
        $empty = ['lat' => null, 'long' => null, 'captured_at' => null];

        if (! function_exists('exif_read_data')) {
            return $empty;
        }

        $exif = @exif_read_data($path);

        if ($exif === false) {
            return $empty;
        }

        return [
            'lat' => $this->coordinate($exif, 'GPSLatitude', 'GPSLatitudeRef', 'S'),
            'long' => $this->coordinate($exif, 'GPSLongitude', 'GPSLongitudeRef', 'W'),
            'captured_at' => $this->capturedAt($exif),
        ];
    }

    private function coordinate(array $exif, string $tag, string $refTag, string $negativeRef): ?float
    {
        if (! isset($exif[$tag], $exif[$refTag]) || ! is_array($exif[$tag]) || count($exif[$tag]) < 3) {
            return null;
        }

        $parts = [];

        foreach (array_slice($exif[$tag], 0, 3) as $rational) {
            $value = $this->rational((string) $rational);

            if ($value === null) {
                return null;
            }

            $parts[] = $value;
        }

        $degrees = $parts[0] + ($parts[1] / 60) + ($parts[2] / 3600);

        if (! is_finite($degrees) || abs($degrees) > 180) {
            return null;
        }

        return mb_strtoupper((string) $exif[$refTag]) === $negativeRef ? -$degrees : $degrees;
    }

    private function rational(string $value): ?float
    {
        if (! str_contains($value, '/')) {
            return is_numeric($value) ? (float) $value : null;
        }

        [$numerator, $denominator] = explode('/', $value, 2);

        if (! is_numeric($numerator) || ! is_numeric($denominator) || (float) $denominator === 0.0) {
            return null;
        }

        return (float) $numerator / (float) $denominator;
    }

    private function capturedAt(array $exif): ?Carbon
    {
        foreach (['DateTimeOriginal', 'DateTimeDigitized', 'DateTime'] as $tag) {
            if (empty($exif[$tag])) {
                continue;
            }

            try {
                return Carbon::createFromFormat('Y:m:d H:i:s', (string) $exif[$tag], 'UTC');
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
