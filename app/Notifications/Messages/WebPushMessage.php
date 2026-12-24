<?php

declare(strict_types=1);

namespace App\Notifications\Messages;

class WebPushMessage
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $path = '/',
        public readonly ?string $tag = null,
    ) {}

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
