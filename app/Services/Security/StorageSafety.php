<?php

declare(strict_types=1);

namespace App\Services\Security;

class StorageSafety
{
    private const PUBLIC_VARIABLE = 'MEDIA_DERIVATIVES_DISK';

    private const IDENTITY_VARIABLE = 'VERIFICATION_DISK';

    private const REQUIRED_SETTINGS = ['key', 'secret', 'bucket', 'endpoint'];

    public function problems(): array
    {
        $public = $this->disk('media.disks.derivatives');
        $identity = $this->disk('verification.disk');

        $private = [
            'MEDIA_UPLOADS_DISK' => $this->disk('media.disks.uploads'),
            'MEDIA_ORIGINALS_DISK' => $this->disk('media.disks.originals'),
            'CHAT_DISK' => $this->disk('chat.disk'),
        ];

        $problems = [];

        foreach ([self::PUBLIC_VARIABLE => $public, self::IDENTITY_VARIABLE => $identity, ...$private] as $variable => $disk) {
            $problem = $this->setupProblem($disk);

            if ($problem !== null) {
                $problems[$variable] = "{$variable} {$problem}";
            }
        }

        foreach ([self::IDENTITY_VARIABLE => $identity, ...$private] as $variable => $disk) {
            if ($this->shares('bucket', $disk, $public)) {
                $problems[$variable] ??= "{$variable} points at the public bucket: anyone could open these files.";
            }
        }

        foreach ($private as $disk) {
            if ($this->shares('bucket', $disk, $identity)) {
                $problems[self::IDENTITY_VARIABLE] ??= self::IDENTITY_VARIABLE.' shares its bucket with other private files. Identity documents need their own.';
            }

            if ($this->shares('key', $disk, $identity)) {
                $problems[self::IDENTITY_VARIABLE] ??= self::IDENTITY_VARIABLE.' shares its access key with other files. Give it a key limited to its own bucket.';
            }

            if (! $this->shares('bucket', $disk, $public) && $this->shares('key', $disk, $public)) {
                $problems[self::PUBLIC_VARIABLE] ??= self::PUBLIC_VARIABLE.' shares its access key with private files. Give it a key limited to the public bucket.';
            }
        }

        if ($this->shares('key', $identity, $public)) {
            $problems[self::IDENTITY_VARIABLE] ??= self::IDENTITY_VARIABLE.' shares its access key with the public bucket. Give it a key limited to its own bucket.';
        }

        if (! isset($problems[self::PUBLIC_VARIABLE]) && ! $this->isPublicAddress((string) ($public['url'] ?? ''))) {
            $problems[] = 'R2_PUBLIC_URL must be an https address on your own domain. An r2.dev address is rate-limited, and the S3 address answers signed requests only.';
        }

        foreach ([$public, $identity, ...array_values($private)] as $disk) {
            if (filled($disk['endpoint'] ?? null) && ! $this->isBareAddress((string) $disk['endpoint'])) {
                $problems['R2_ENDPOINT'] = 'R2_ENDPOINT must be an https address with nothing after the host. A bucket name there sends every file to that bucket.';
            }
        }

        return array_values($problems);
    }

    private function disk(string $setting): array
    {
        return (array) config('filesystems.disks.'.config($setting), []);
    }

    private function setupProblem(array $disk): ?string
    {
        if (($disk['driver'] ?? null) !== 's3') {
            return 'keeps files on the server itself, or names a disk that does not exist. Point it at an R2 bucket.';
        }

        $missing = array_filter(self::REQUIRED_SETTINGS, fn (string $setting): bool => blank($disk[$setting] ?? null));

        if ($missing !== []) {
            return 'points at a bucket with no '.implode(', ', $missing).'.';
        }

        return ($disk['throw'] ?? false) === true ? null : 'points at a disk that hides failed saves. Set its `throw` option to true.';
    }

    private function shares(string $setting, array $disk, array $other): bool
    {
        return filled($disk[$setting] ?? null) && ($disk[$setting] === ($other[$setting] ?? null));
    }

    private function isPublicAddress(string $url): bool
    {
        $host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));

        return parse_url($url, PHP_URL_SCHEME) === 'https' && $host !== ''
            && ! str_ends_with($host, '.r2.dev') && ! str_ends_with($host, '.r2.cloudflarestorage.com');
    }

    private function isBareAddress(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && filled($parts['host'] ?? null)
            && trim($parts['path'] ?? '', '/') === ''
            && ! isset($parts['query']) && ! isset($parts['fragment']);
    }
}
