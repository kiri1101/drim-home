<?php

declare(strict_types=1);

namespace App\Enums;

enum PhotoProblem: string
{
    case UNREADABLE = 'unreadable';
    case PROCESSING = 'processing';
    case TOO_SMALL = 'too_small';
    case TOO_BLURRED = 'too_blurred';
    case DUPLICATE = 'duplicate';

    public function errorCode(): string
    {
        return match ($this) {
            self::UNREADABLE => 'LISTING_PHOTO_UNREADABLE',
            self::PROCESSING => 'LISTING_PHOTOS_PROCESSING',
            self::TOO_SMALL => 'LISTING_PHOTO_TOO_SMALL',
            self::TOO_BLURRED => 'LISTING_PHOTO_TOO_BLURRED',
            self::DUPLICATE => 'LISTING_PHOTO_DUPLICATE',
        };
    }
}
