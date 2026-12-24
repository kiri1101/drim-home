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

    public function dimensions(string $path): array
    {
        $size = @getimagesize($path);

        if ($size === false || ($size[0] ?? 0) < 1 || ($size[1] ?? 0) < 1) {
            throw UnprocessableImageException::undecodable($path, 'not a readable image');
        }

        return ['width' => (int) $size[0], 'height' => (int) $size[1]];
    }

    public function encode(string $path, int $width, string $format, int $quality): string
    {
        try {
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

    private function encoderFor(string $format, int $quality): WebpEncoder|AvifEncoder|PngEncoder|JpegEncoder
    {
        return match ($format) {
            'webp' => new WebpEncoder(quality: $quality, strip: true),
            'avif' => new AvifEncoder(quality: $quality, strip: true),
            'png' => new PngEncoder(strip: true),
            default => new JpegEncoder(quality: $quality, progressive: true, strip: true),
        };
    }

    public function encodeImage(ImageInterface $image, string $format, int $quality): string
    {
        return (string) $image->encode($this->encoderFor($format, $quality));
    }
}
