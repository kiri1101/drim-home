<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Exceptions\Media\UnprocessableImageException;
use GdImage;

/**
 * Two cheap, deterministic descriptions of an image: what it looks like, and how
 * sharp it is.
 *
 * No model, no service, no API key. Both are classical image processing that runs
 * in milliseconds on a queue worker — which is the whole reason the "do we need
 * AI for this" question answers itself.
 */
class ImageSignature
{
    /** Hash grid. 9 columns give 8 comparisons per row, so 8 rows = 64 bits. */
    private const HASH_W = 9;

    private const HASH_H = 8;

    /** Sharpness is measured on a downscale — absolute size would make the score depend on megapixels. */
    private const SHARPNESS_W = 256;

    /**
     * 64-bit difference hash, hex encoded.
     *
     * dHash rather than a DCT-based pHash: it compares each pixel with its right
     * neighbour on a 9×8 greyscale thumbnail, so it describes *gradient direction*
     * rather than absolute values. That makes it naturally immune to the things
     * that change when a photo is re-uploaded — rescaling, recompression, a
     * brightness shift — while staying a few dozen lines with no DCT to get wrong.
     *
     * Similarity is Hamming distance, never equality: two encodings of the same
     * room differ by a handful of bits, which is exactly the case worth catching.
     *
     * @throws UnprocessableImageException
     */
    public function perceptualHash(string $path): string
    {
        $thumb = $this->greyscaleThumbnail($path, self::HASH_W, self::HASH_H);

        $bits = '';

        for ($y = 0; $y < self::HASH_H; $y++) {
            for ($x = 0; $x < self::HASH_W - 1; $x++) {
                $bits .= $this->luma($thumb, $x, $y) < $this->luma($thumb, $x + 1, $y) ? '1' : '0';
            }
        }

        imagedestroy($thumb);

        $hex = '';

        foreach (str_split($bits, 4) as $nibble) {
            $hex .= dechex((int) bindec($nibble));
        }

        return $hex;
    }

    /**
     * Variance of the Laplacian — higher is sharper.
     *
     * A blurred image has little high-frequency content, so the second derivative
     * is near zero everywhere and its variance collapses. It is the standard
     * cheap focus measure and needs no training data.
     *
     * Computed by hand rather than with `imageconvolution()`, which clamps results
     * to 0–255 and would discard every negative response — destroying precisely
     * the signal being measured.
     *
     * The number is **unitless and content-dependent**: a picture of a blank wall
     * scores low while being perfectly in focus. Treat it as "clearly unusable vs
     * plausibly fine", never as a quality ranking.
     *
     * @throws UnprocessableImageException
     */
    public function sharpness(string $path): float
    {
        $size = @getimagesize($path);

        if ($size === false) {
            throw UnprocessableImageException::undecodable($path, 'not a readable image');
        }

        $height = max(1, (int) round(self::SHARPNESS_W * ($size[1] / max(1, $size[0]))));
        $thumb = $this->greyscaleThumbnail($path, self::SHARPNESS_W, $height);

        $w = imagesx($thumb);
        $h = imagesy($thumb);

        if ($w < 3 || $h < 3) {
            imagedestroy($thumb);

            return 0.0;
        }

        $sum = 0.0;
        $sumSquares = 0.0;
        $count = 0;

        for ($y = 1; $y < $h - 1; $y++) {
            for ($x = 1; $x < $w - 1; $x++) {
                // 4-neighbour Laplacian kernel.
                $value = $this->luma($thumb, $x - 1, $y)
                    + $this->luma($thumb, $x + 1, $y)
                    + $this->luma($thumb, $x, $y - 1)
                    + $this->luma($thumb, $x, $y + 1)
                    - (4 * $this->luma($thumb, $x, $y));

                $sum += $value;
                $sumSquares += $value * $value;
                $count++;
            }
        }

        imagedestroy($thumb);

        if ($count === 0) {
            return 0.0;
        }

        $mean = $sum / $count;

        return round(($sumSquares / $count) - ($mean * $mean), 4);
    }

    /**
     * Bits differing between two hashes.
     *
     * Returns the full width when either side is missing, so an unknown hash can
     * never be mistaken for a match.
     */
    public static function distance(?string $a, ?string $b): int
    {
        if ($a === null || $b === null || strlen($a) !== strlen($b)) {
            return 64;
        }

        $distance = 0;

        foreach (str_split($a) as $i => $char) {
            $xor = hexdec($char) ^ hexdec($b[$i]);

            // 4 bits per hex digit.
            for ($bit = 0; $bit < 4; $bit++) {
                $distance += ($xor >> $bit) & 1;
            }
        }

        return $distance;
    }

    /**
     * @throws UnprocessableImageException
     */
    private function greyscaleThumbnail(string $path, int $width, int $height): GdImage
    {
        $source = @imagecreatefromstring((string) @file_get_contents($path));

        if ($source === false) {
            throw UnprocessableImageException::undecodable($path, 'not a readable image');
        }

        $thumb = imagecreatetruecolor($width, $height);
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        imagedestroy($source);

        imagefilter($thumb, IMG_FILTER_GRAYSCALE);

        return $thumb;
    }

    private function luma(GdImage $image, int $x, int $y): int
    {
        // Greyscale already, so any channel carries the value.
        return imagecolorat($image, $x, $y) & 0xFF;
    }
}
