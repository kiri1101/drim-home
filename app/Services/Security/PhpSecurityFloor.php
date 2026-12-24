<?php

declare(strict_types=1);

namespace App\Services\Security;

final class PhpSecurityFloor
{
    public const FIXED_RELEASES = [
        '8.3' => '8.3.36',
        '8.4' => '8.4.27',
        '8.5' => '8.5.12',
    ];

    public const REASON = 'CVE-2026-109618 and CVE-2026-109619 (unauthenticated remote code execution)';

    public function __construct(public readonly string $running = PHP_VERSION) {}

    public function problem(): ?string
    {
        $fixed = preg_match('/^(\d+)\.(\d+)\./', $this->running, $parts) === 1
            ? (self::FIXED_RELEASES["{$parts[1]}.{$parts[2]}"] ?? null)
            : null;

        if ($fixed === null) {
            return "PHP {$this->running} is not a version this guard knows the fixed release of. Once you've checked which of its releases fixes ".self::REASON.', add it to '.self::class.'::FIXED_RELEASES.';
        }

        return version_compare($this->running, $fixed, '<')
            ? "PHP {$this->running} lacks the fixes for ".self::REASON.": upgrade to {$fixed} or later, then restart PHP-FPM."
            : null;
    }
}
