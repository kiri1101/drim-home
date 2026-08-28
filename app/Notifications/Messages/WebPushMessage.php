<?php

declare(strict_types=1);

namespace App\Notifications\Messages;

/**
 * What a push notification says and where it goes.
 *
 * Deliberately small. A push payload is encrypted per device and there is a
 * 4KB ceiling on it across push services, so this carries a pointer into the
 * app rather than the content itself — the app fetches the detail when opened,
 * which also means a notification cannot go stale in a push service's queue.
 */
class WebPushMessage
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        /** Path within the SPA, not an absolute URL — the host comes from config. */
        public readonly string $path = '/',
        /**
         * Collapse key. Two notifications sharing a tag replace each other on the
         * device rather than stacking, which is what stops three "your plan
         * expires" reminders piling up on a lock screen.
         */
        public readonly ?string $tag = null,
    ) {}

    /**
     * The Declarative Web Push shape (RFC 8030 `web_push: 8030`).
     *
     * iOS 18.4+ renders this with **no service worker involved**; Chrome hands
     * the raw JSON to the worker, which reads the same `notification` object. So
     * one payload serves both platforms — the alternative would be branching on
     * a user agent that the push service has already discarded by the time the
     * message is delivered.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $base = rtrim((string) config('app.frontend_url', ''), '/');

        return [
            'web_push' => 8030,
            'notification' => array_filter([
                'title' => $this->title,
                'body' => $this->body,
                'navigate' => $base.'/'.ltrim($this->path, '/'),
                'tag' => $this->tag,
            ], static fn ($value): bool => $value !== null),
        ];
    }
}
