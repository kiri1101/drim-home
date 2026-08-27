<?php

declare(strict_types=1);

namespace App\Exceptions\Media;

use RuntimeException;

/**
 * The upload cannot be turned into derivatives.
 *
 * Thrown for files that are structurally unusable — not decodable as an image,
 * or so large that decoding would exhaust the worker. Distinct from a quality
 * rejection (too small, too blurry), which is a publish-time judgement about a
 * perfectly valid image and belongs on a different path.
 */
class UnprocessableImageException extends RuntimeException
{
    public static function tooManyPixels(int $pixels, int $max): self
    {
        return new self(sprintf(
            'Image decodes to %s pixels, above the %s limit.',
            number_format($pixels),
            number_format($max),
        ));
    }

    public static function undecodable(string $path, string $reason): self
    {
        return new self("Could not decode image at {$path}: {$reason}");
    }
}
