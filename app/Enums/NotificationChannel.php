<?php

declare(strict_types=1);

namespace App\Enums;

use App\Notifications\Channels\WebPushChannel;

/**
 * The delivery channels an admin may configure on a notification type.
 *
 * A closed vocabulary rather than free strings: `default_channels` is now
 * editable through the admin API, and an unrecognised value there would be
 * accepted, stored, and then silently dropped at delivery — a notification type
 * that looks configured and sends nothing.
 */
enum NotificationChannel: string
{
    case Database = 'database';
    case Mail = 'mail';
    case WebPush = 'webpush';

    /**
     * What Laravel's notification system expects: a driver name for the built-in
     * channels, a class name for the custom one.
     */
    public function driver(): string
    {
        return match ($this) {
            self::Database => 'database',
            self::Mail => 'mail',
            self::WebPush => WebPushChannel::class,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Database => 'In-app',
            self::Mail => 'Email',
            self::WebPush => 'Push notification',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
