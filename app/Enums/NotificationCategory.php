<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Grouping + mutability tier for notification types. CRITICAL notifications
 * (security signals) cannot be muted by users; the rest can.
 */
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

    /**
     * Whether a user may silence notifications of this category. Security-grade
     * notices stay on regardless of preference.
     */
    public function isMutable(): bool
    {
        return $this !== self::Critical;
    }
}
