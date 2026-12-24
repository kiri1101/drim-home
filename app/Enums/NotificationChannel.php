<?php

declare(strict_types=1);

namespace App\Enums;

use App\Notifications\Channels\WebPushChannel;

enum NotificationChannel: string
{
    case Database = 'database';
    case Mail = 'mail';
    case WebPush = 'webpush';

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

    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
