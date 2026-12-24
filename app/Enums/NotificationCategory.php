<?php

declare(strict_types=1);

namespace App\Enums;

enum NotificationCategory: string
{
    case Critical = 'critical';
    case Important = 'important';
    case Informational = 'informational';

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Critical',
            self::Important => 'Important',
            self::Informational => 'Informational',
        };
    }

    public function isMutable(): bool
    {
        return $this !== self::Critical;
    }
}
