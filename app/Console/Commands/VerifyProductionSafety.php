<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Dedoc\Scramble\Scramble;
use Illuminate\Console\Command;

/**
 * Deployment guard: asserts that nothing which is safe only in development has
 * followed the code into production — dev packages, debug output, placeholder
 * credentials from `.env.example`, or developer origins on the CORS allow-list.
 *
 * Run as part of the deploy pipeline: `php artisan app:verify-production-safety`
 * Returns exit code 1 if any check fails — blocks deployment.
 */
class VerifyProductionSafety extends Command
{
    /** The Reverb secret committed to .env.example — valid for local use only. */
    private const PLACEHOLDER_REVERB_SECRET = 'drim-home-secret';

    protected $signature = 'app:verify-production-safety';

    protected $description = 'Verify production environment safety (no dev packages, debug off, no placeholder secrets or developer CORS origins)';

    public function handle(): int
    {
        $failed = false;

        // Check 1: Scramble must not be installed in production
        if (class_exists(Scramble::class)) {
            $this->error('[FAIL] dedoc/scramble is installed. Run `composer install --no-dev` for production.');
            $failed = true;
        } else {
            $this->info('[PASS] dedoc/scramble is not installed.');
        }

        // Check 2: APP_DEBUG must be false
        if (config('app.debug')) {
            $this->error('[FAIL] APP_DEBUG is true. Set APP_DEBUG=false in production.');
            $failed = true;
        } else {
            $this->info('[PASS] APP_DEBUG is false.');
        }

        // Check 3: APP_ENV should be production
        if (! app()->environment('production')) {
            $this->warn('[WARN] APP_ENV is "'.app()->environment().'", expected "production".');
        } else {
            $this->info('[PASS] APP_ENV is production.');
        }

        // Check 4: the Reverb secret must not be the value shipped in .env.example
        if ($this->reverbSecretIsUnsafe()) {
            $this->error('[FAIL] REVERB_APP_SECRET is empty or still the .env.example placeholder. Generate a unique secret.');
            $failed = true;
        } else {
            $this->info('[PASS] REVERB_APP_SECRET is set to a non-default value.');
        }

        // Check 5: no developer origins on the credentialed CORS allow-list
        $unsafeOrigins = $this->unsafeCorsOrigins();

        if ($unsafeOrigins !== []) {
            $this->error('[FAIL] CORS allow-list contains non-production origins: '.implode(', ', $unsafeOrigins).'. Set CORS_ALLOWED_ORIGINS to the real frontend origins.');
            $failed = true;
        } else {
            $this->info('[PASS] CORS allow-list contains only production origins.');
        }

        if ($failed) {
            $this->newLine();
            $this->error('Production safety checks FAILED. Fix the issues above before deploying.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('All production safety checks passed.');

        return self::SUCCESS;
    }

    /**
     * The Reverb secret signs broadcast auth responses. `.env.example` ships a
     * placeholder so local development works out of the box; deployed verbatim
     * that placeholder is a publicly-known signing key (audit SEC-16).
     */
    private function reverbSecretIsUnsafe(): bool
    {
        $secret = (string) config('broadcasting.connections.reverb.secret');

        return $secret === '' || $secret === self::PLACEHOLDER_REVERB_SECRET;
    }

    /**
     * Origins that must never reach a credentialed production CORS allow-list:
     * a wildcard, or anything resolving to a developer machine (audit SEC-15).
     *
     * @return list<string>
     */
    private function unsafeCorsOrigins(): array
    {
        /** @var list<string> $origins */
        $origins = (array) config('cors.allowed_origins', []);

        return array_values(array_filter($origins, function (string $origin): bool {
            if ($origin === '*') {
                return true;
            }

            $host = mb_strtolower((string) (parse_url($origin, PHP_URL_HOST) ?: $origin));

            return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
                || str_ends_with($host, '.localhost');
        }));
    }
}
