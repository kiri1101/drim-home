<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Support\Carbon;

/**
 * Reads what is worth keeping out of a photo's EXIF, so the rest can be destroyed.
 *
 * The GPS is extracted rather than merely stripped because the coordinates are a
 * useful review signal (#114) and are only dangerous while attached to a
 * downloadable file. After the pipeline runs, no stored file carries them and
 * the numbers live in structured columns instead.
 *
 * Everything here fails soft. A photo with no EXIF, truncated EXIF, or EXIF from
 * a camera with unusual tags is the common case, not an error — most listing
 * photos arrive via WhatsApp, which strips metadata on send.
 */
class ExifReader
{
    /**
     * @return array{lat: float|null, long: float|null, captured_at: Carbon|null}
     */
    public function read(string $path): array
    {
        $empty = ['lat' => null, 'long' => null, 'captured_at' => null];

        if (! function_exists('exif_read_data')) {
            return $empty;
        }

        // Warnings suppressed deliberately: exif_read_data emits one for any file
        // without an APP1 segment, which is most of them.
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

    /**
     * EXIF stores coordinates as three rationals — degrees, minutes, seconds —
     * with the hemisphere in a separate Ref tag. A value with no Ref is
     * ambiguous rather than positive, so it is discarded.
     *
     * @param  array<string, mixed>  $exif
     * @param  string  $negativeRef  the Ref value meaning "south" or "west"
     */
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

    /**
     * EXIF rationals arrive as "num/den" strings. A zero denominator is a
     * malformed tag, not a zero value.
     */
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

    /**
     * @param  array<string, mixed>  $exif
     */
    private function capturedAt(array $exif): ?Carbon
    {
        foreach (['DateTimeOriginal', 'DateTimeDigitized', 'DateTime'] as $tag) {
            if (empty($exif[$tag])) {
                continue;
            }

            try {
                // EXIF's own format, and it carries no timezone — so it is read
                // as UTC rather than guessed at. A wrong timezone on a capture
                // time is worse than a coarse one.
                return Carbon::createFromFormat('Y:m:d H:i:s', (string) $exif[$tag], 'UTC');
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
