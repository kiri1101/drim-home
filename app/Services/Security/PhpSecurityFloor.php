<?php

declare(strict_types=1);

namespace App\Services\Security;

/**
 * Whether the PHP running the app has the critical security fixes it needs (#248).
 *
 * On 2026-10-21 PHP fixed CVE-2026-109618 and CVE-2026-109619 ("php2shell"),
 * which let anyone run code on a PHP server without signing in. The PHP
 * project lists no complete mitigation, only upgrading, so the deploy guard
 * refuses any build older than the first fixed release of its minor version.
 *
 * A minor version missing from the table fails too: a new PHP version is
 * added deliberately, once someone has checked it carries the fixes. The next
 * PHP security release is one line in FIXED_RELEASES, with REASON updated.
 */
final class PhpSecurityFloor
{
    /**
     * The first release of each minor version that has every fix in REASON.
     *
     * @var array<string, string>
     */
    public const FIXED_RELEASES = [
        '8.3' => '8.3.36',
        '8.4' => '8.4.27',
        '8.5' => '8.5.12',
    ];

    /** What the releases above fix, as the guard names it. */
    public const REASON = 'CVE-2026-109618 and CVE-2026-109619 (unauthenticated remote code execution)';

    /**
     * @param  string  $running  the PHP version to judge: the one running this process unless a test names another
     */
    public function __construct(public readonly string $running = PHP_VERSION) {}

    /**
     * Why this PHP must not serve the app, or null when it has the fixes.
     *
     * The whole version string is compared, which version_compare() gets right
     * on both counts that matter. A distribution's build tag starts with a
     * digit (`8.4.27-1+ubuntu24.04.1+deb.sury.org+1`) and ranks above the bare
     * release. A pre-release (`8.4.27RC1`, `8.4.27-dev`) ranks below it, and
     * rightly fails: a release candidate may predate an embargoed fix.
     */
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
