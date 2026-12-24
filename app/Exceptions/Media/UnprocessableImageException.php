<?php

declare(strict_types=1);

namespace App\Exceptions\Media;

use RuntimeException;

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
