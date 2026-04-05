<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Dedoc\Scramble\Scramble;
use Illuminate\Console\Command;

/**
 * Deployment guard: asserts production-unsafe packages are absent and debug is off.
 *
 * Run as part of the deploy pipeline: `php artisan app:verify-production-safety`
 * Returns exit code 1 if any check fails — blocks deployment.
 */
class VerifyProductionSafety extends Command
{
    protected $signature = 'app:verify-production-safety';

    protected $description = 'Verify production environment safety (no dev packages, debug off)';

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

        if ($failed) {
            $this->newLine();
            $this->error('Production safety checks FAILED. Fix the issues above before deploying.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('All production safety checks passed.');

        return self::SUCCESS;
    }
}
