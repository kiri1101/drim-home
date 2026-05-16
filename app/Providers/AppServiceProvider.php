<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Subscription\FeatureGateService;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use GeoIp2\Database\Reader;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FeatureGateService::class);

        $this->app->singleton(Reader::class, function (): Reader {
            $path = (string) config('geoip.database_path');

            if ($path === '' || ! is_file($path)) {
                throw new \RuntimeException(
                    "GeoIP database not found at '{$path}'. Run `php artisan geoip:update`.",
                );
            }

            return new Reader($path);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureApiDocs();
        $this->assertVerificationPepperConfigured();
        $this->assertGeoIpConfigured();
    }

    /**
     * Fail fast outside local/testing if VERIFICATION_HASH_PEPPER is empty.
     * The pepper is the only thing standing between a leaked DB and brute-forced
     * national ID numbers, so a missing value in non-dev environments is fatal.
     */
    private function assertVerificationPepperConfigured(): void
    {
        if ($this->app->environment('local', 'testing')) {
            return;
        }

        if ((string) config('verification.hash_pepper') === '') {
            throw new \RuntimeException('VERIFICATION_HASH_PEPPER must be set in non-local environments.');
        }
    }

    /**
     * Fail fast outside local/testing if MaxMind credentials are missing.
     * The GeoIP database is downloaded with these creds and provides the IP-fallback
     * branch of country inference at registration; without it, only phone-based
     * inference works. The local .mmdb file is allowed to be absent — it's seeded
     * post-deploy via `php artisan geoip:update`.
     */
    private function assertGeoIpConfigured(): void
    {
        if ($this->app->environment('local', 'testing')) {
            return;
        }

        if ((string) config('geoip.license_key') === '') {
            throw new \RuntimeException('MAXMIND_LICENSE_KEY must be set in non-local environments.');
        }
    }

    /**
     * Configure Scramble API documentation access.
     *
     * Security layers:
     * 1. require-dev only — absent from production via `composer install --no-dev`
     * 2. Routes suppressed in production — even if package leaks, no endpoints registered
     * 3. Gate: local/testing = open, test/staging VPS = admin only, production = denied
     * 4. Middleware in config/scramble.php: RestrictedDocsAccess enforces the gate
     */
    private function configureApiDocs(): void
    {
        if (! class_exists(Scramble::class)) {
            return;
        }

        // Layer 2: suppress default routes in production
        if ($this->app->environment('production')) {
            Scramble::ignoreDefaultRoutes();

            return;
        }

        // Add Sanctum bearer token as the default security scheme
        Scramble::afterOpenApiGenerated(function (OpenApi $openApi) {
            $openApi->secure(
                SecurityScheme::http('bearer', 'sanctum')
                    ->setDescription('Sanctum bearer token obtained via /api/v1/auth/login or /api/v1/auth/register')
            );
        });

        // Layer 3: gate — local/testing = open, non-local = admin only
        Gate::define('viewApiDocs', function ($user = null) {
            if ($this->app->environment('local', 'testing')) {
                return true;
            }

            // test VPS / staging: only authenticated admins
            return $user?->hasRole('admin') ?? false;
        });
    }
}
