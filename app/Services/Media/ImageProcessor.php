<?php

declare(strict_types=1);

namespace App\Services\Media;

interface ImageProcessor
{
    public function dimensions(string $path): array;

    public function encode(string $path, int $width, string $format, int $quality): string;

    public function stripMetadata(string $path, int $quality): string;
}
