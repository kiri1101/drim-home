<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Exceptions\Media\UnprocessableImageException;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\AvifEncoder;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

/**
 * Intervention Image v4, driven by `media.driver`.
 *
 * The driver is resolved once per instance rather than per call: the service is
 * a singleton, and a queue worker processing a backlog would otherwise rebuild
 * the manager for every derivative of every image.
 */
class InterventionImageProcessor implements ImageProcessor
{
    private ImageManager $manager;

    public function __construct(?string $driver = null)
    {
        $driver ??= (string) config('media.driver', 'gd');

        $this->manager = new ImageManager(match ($driver) {
            'imagick' => new ImagickDriver,
            default => new GdDriver,
        });
    }

    /**
     * @return array{width: int, height: int}
     */
    public function dimensions(string $path): array
    {
        // getimagesize reads the header only — it never allocates a pixel
        // buffer, which is exactly what makes it safe to call on a file whose
        // decoded size has not yet been vetted.
        $size = @getimagesize($path);

        if ($size === false || ($size[0] ?? 0) < 1 || ($size[1] ?? 0) < 1) {
            throw UnprocessableImageException::undecodable($path, 'not a readable image');
        }

        return ['width' => (int) $size[0], 'height' => (int) $size[1]];
    }

    public function encode(string $path, int $width, string $format, int $quality): string
    {
        try {
            // scaleDown, not scale: a no-op when the source is already narrower,
            // so a small original is never blown up into a bigger, worse file.
            $image = $this->manager->decodePath($path)->scaleDown(width: $width);

            return (string) $image->encode($this->encoderFor($format, $quality));
        } catch (Throwable $e) {
            throw UnprocessableImageException::undecodable($path, $e->getMessage());
        }
    }

    public function stripMetadata(string $path, int $quality): string
    {
        try {
            return (string) $this->manager->decodePath($path)
                ->encode(new JpegEncoder(quality: $quality, strip: true));
        } catch (Throwable $e) {
            throw UnprocessableImageException::undecodable($path, $e->getMessage());
        }
    }

    /**
     * `strip: true` on every encoder, always.
     *
     * Re-encoding through a pixel buffer already discards metadata as a side
     * effect, but relying on a side effect for a privacy guarantee is how the
     * guarantee quietly stops holding — a future driver, or an encoder that
     * learns to preserve EXIF, would reintroduce #114 with nothing to catch it.
     * Asking explicitly costs nothing and states the intent.
     */
    private function encoderFor(string $format, int $quality): WebpEncoder|AvifEncoder|PngEncoder|JpegEncoder
    {
        return match ($format) {
            'webp' => new WebpEncoder(quality: $quality, strip: true),
            'avif' => new AvifEncoder(quality: $quality, strip: true),
            'png' => new PngEncoder(strip: true),
            // Progressive: the image resolves in passes rather than top-to-bottom,
            // which is the difference between "loading" and "nearly there" on the
            // slow mobile connections most of this app's users are on.
            default => new JpegEncoder(quality: $quality, progressive: true, strip: true),
        };
    }

    /**
     * Kept for callers that already hold a decoded image.
     */
    public function encodeImage(ImageInterface $image, string $format, int $quality): string
    {
        return (string) $image->encode($this->encoderFor($format, $quality));
    }
}
