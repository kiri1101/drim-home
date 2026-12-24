<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\NotificationType;

class NotificationTypeRegistry
{
    private array $memo = [];

    public function find(string $key): ?NotificationType
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = NotificationType::query()->where('key', $key)->first();
        }

        return $this->memo[$key];
    }

    public function channelsFor(string $key): ?array
    {
        $type = $this->find($key);

        if ($type === null) {
            return null;
        }

        $channels = array_values(array_filter(
            (array) ($type->default_channels ?? []),
            static fn ($channel): bool => is_string($channel) && $channel !== '',
        ));

        return $channels;
    }

    public function forget(): void
    {
        $this->memo = [];
    }
}
