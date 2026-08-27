<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Exceptions\Media\UnprocessableImageException;

/**
 * The image engine, behind an interface so it stays a configuration choice.
 *
 * GD is the default because it is the only engine present in every environment
 * this code runs in. Imagick and libvips are both faster and better on large
 * files, and neither is installed locally or in CI — defaulting to one would
 * mean a pipeline that cannot be tested where it is written.
 *
 * Keeping the surface this small is what makes swapping engines cheap: three
 * operations, no engine types leaking through the boundary.
 */
interface ImageProcessor
{
    /**
     * Source dimensions, read without decoding the image.
     *
     * Separate from encoding because the pixel-count guard has to run *before*
     * anything allocates a buffer — checking after decoding defeats the point.
     *
     * @return array{width: int, height: int}
     *
     * @throws UnprocessableImageException when the file is not a decodable image
     */
    public function dimensions(string $path): array;

    /**
     * Scale down to at most `$width` and encode, returning the encoded bytes.
     *
     * Never upscales: a source narrower than `$width` is encoded at its own size
     * so the caller can decide to skip that rung. Re-encoding also drops all
     * metadata, which is how EXIF removal happens — it falls out of producing a
     * derivative at all rather than being a separate step.
     *
     * @throws UnprocessableImageException
     */
    public function encode(string $path, int $width, string $format, int $quality): string;

    /**
     * Re-encode at full size, stripping metadata, for the archival original.
     *
     * @throws UnprocessableImageException
     */
    public function stripMetadata(string $path, int $quality): string;
}
