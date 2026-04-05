<?php

declare(strict_types=1);

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureApiDocs();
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
