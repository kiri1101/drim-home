<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Exceptions\Media\UnprocessableImageException;
use GdImage;

class ImageSignature
{
    private const HASH_W = 9;

    private const HASH_H = 8;

    private const SHARPNESS_W = 256;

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

    public static function distance(?string $a, ?string $b): int
    {
        if ($a === null || $b === null || strlen($a) !== strlen($b)) {
            return 64;
        }

        $distance = 0;

        foreach (str_split($a) as $i => $char) {
            $xor = hexdec($char) ^ hexdec($b[$i]);

            for ($bit = 0; $bit < 4; $bit++) {
                $distance += ($xor >> $bit) & 1;
            }
        }

        return $distance;
    }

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
        return imagecolorat($image, $x, $y) & 0xFF;
    }
}
