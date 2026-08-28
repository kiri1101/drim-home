<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\NotificationType;

/**
 * Reads the notification type registry, once per request or queued job.
 *
 * Registered as a **scoped** binding rather than a singleton: the registry is
 * admin-editable, and a singleton on a long-lived queue worker would keep
 * serving the state it saw when the worker booted. A scoped instance is rebuilt
 * for every job, so an admin muting a type or adding a channel takes effect on
 * the next notification rather than the next deploy.
 *
 * Memoized within that scope because a single send asks twice — once for the
 * preference gate, once to resolve channels.
 */
class NotificationTypeRegistry
{
    /** @var array<string, NotificationType|null> */
    private array $memo = [];

    public function find(string $key): ?NotificationType
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = NotificationType::query()->where('key', $key)->first();
        }

        return $this->memo[$key];
    }

    /**
     * Channels an admin has configured for this type, or null when the type is
     * not registered at all.
     *
     * A null return means "not governed by the registry" — the notification's own
     * declaration stands. That is how the account-critical mail notifications stay
     * un-silenceable: they are deliberately absent from the registry.
     *
     * @return list<string>|null
     */
    public function channelsFor(string $key): ?array
    {
        $type = $this->find($key);

        if ($type === null) {
            return null;
        }

        /** @var list<string> $channels */
        $channels = array_values(array_filter(
            (array) ($type->default_channels ?? []),
            static fn ($channel): bool => is_string($channel) && $channel !== '',
        ));

        return $channels;
    }

    /**
     * Drop the memo. Used after an admin write inside the same request, so the
     * response reflects what was just saved.
     */
    public function forget(): void
    {
        $this->memo = [];
    }
}
