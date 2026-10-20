<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Listing\CatalogueCache;
use App\Services\Media\ImageProcessor;
use App\Services\Media\InterventionImageProcessor;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Subscription\FeatureGateService;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use GeoIp2\Database\Reader;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Minishlink\WebPush\WebPush;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FeatureGateService::class);

        // One instance per request: CatalogueCache::batch() holds its state.
        $this->app->singleton(CatalogueCache::class);

        /*
         * The image engine is a configuration choice, not a code one. Binding the
         * interface here is what lets `media.driver` move between GD, Imagick and
         * a future libvips driver without a caller changing.
         *
         * Singleton because a queue worker grinding through a backlog would
         * otherwise rebuild the manager for every derivative of every image.
         */
        /*
         * Scoped, not singleton. The registry is admin-editable, and a singleton
         * on a long-lived queue worker would keep serving the state it saw when
         * the worker booted — an admin enabling push would take effect on the
         * next deploy rather than the next job.
         */
        $this->app->scoped(NotificationTypeRegistry::class);

        $this->app->singleton(ImageProcessor::class, fn (): ImageProcessor => new InterventionImageProcessor);

        /*
         * One WebPush client, configured from the VAPID keypair. Bound here so
         * the channel can be handed a test double, and so an environment with no
         * keys still resolves — the channel checks configuration itself and
         * degrades to sending nothing rather than throwing.
         */
        $this->app->bind(WebPush::class, fn (): WebPush => new WebPush(
            ['VAPID' => [
                'subject' => (string) config('webpush.vapid.subject'),
                'publicKey' => (string) config('webpush.vapid.public_key'),
                'privateKey' => (string) config('webpush.vapid.private_key'),
            ]],
            [
                'TTL' => (int) config('webpush.ttl'),
                'urgency' => (string) config('webpush.urgency'),
            ],
            /*
             * v11 takes a PSR-18 client here, not a timeout — per its own
             * docblock, "configure timeouts/proxies/redirects directly on this
             * client instance". Passing an int silently type-errors at
             * construction, which surfaces only when something first tries to
             * push.
             */
            new GuzzleClient(['timeout' => (int) config('webpush.timeout')]),
        ));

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
        $this->configureRateLimiting();
        $this->assertVerificationPepperConfigured();
        $this->assertGeoIpConfigured();
    }

    /**
     * Named rate limiters applied in routes/api.php.
     *
     * - `api`: baseline for the authenticated group, keyed per user (falls back
     *   to IP for the rare unauthenticated edge so the key is never null).
     * - `sensitive`: tight cap on deliberate, low-frequency writes (identity
     *   verification + report submission) to blunt spam/abuse.
     * - `webhook`: per-IP cap on the public CinetPay callback — high enough for
     *   legitimate gateway retries, low enough to blunt flooding. Signature
     *   verification still happens inside the handler.
     * - `login` / `register`: split out of the old shared `throttle:10,1` on the
     *   auth group (audit SEC-12). See the notes on each below.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): array => $this->visitorLimits($request, (int) config('throttle.api_per_minute')));

        // Every unauthenticated read: reference data, plans, listings, agents (Phase C1).
        RateLimiter::for('public', fn (Request $request): array => $this->visitorLimits($request, (int) config('throttle.public_per_minute')));

        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute((int) config('throttle.sensitive_per_minute'))->by((string) ($request->user()?->id ?? $request->ip())));

        RateLimiter::for('webhook', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));

        /*
         * The account limiters count per visitor (the device the Nuxt server
         * vouches for, else the address), under a per-IP ceiling (#224), as the
         * api and public limiters do: on mobile data thousands of phones share one
         * address, and strangers on it must not use up each other's budget.
         *
         * Sign-in, all of which must pass:
         *  - per (email + visitor): the tight one. No human makes 5 attempts a
         *    minute on one account from one device.
         *  - per visitor: caps one device spraying many accounts, which the first
         *    limit would otherwise miss (each email gets its own bucket).
         *  - the per-IP ceiling: stops a client that drops cookies, which gets a
         *    fresh device, and a fresh budget, on every request.
         *
         * None of them sees a distributed attack on ONE account, since every request
         * lands in a different bucket. The per-account failed-login counter in
         * AuthService::login covers that case.
         */
        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by($this->accountEmail($request).'|'.$this->visitorKey($request)),
            Limit::perMinute(20)->by($this->visitorKey($request)),
            $this->accountCeiling($request),
        ]);

        // Registration is a once-per-user action: 5 a minute per device leaves room
        // for a retried form without permitting bulk account creation.
        RateLimiter::for('register', fn (Request $request): array => [
            Limit::perMinute(5)->by($this->visitorKey($request)),
            $this->accountCeiling($request),
        ]);

        /*
         * Password recovery, like sign-in. The per-email budget stays independent
         * of the device: it caps how often a stranger can send mail to somebody
         * else's inbox through this endpoint, from however many devices.
         */
        RateLimiter::for('password-reset', fn (Request $request): array => [
            Limit::perMinute(3)->by($this->accountEmail($request).'|password-reset'),
            Limit::perMinute(10)->by($this->visitorKey($request)),
            $this->accountCeiling($request),
        ]);
    }

    /**
     * The per-IP ceiling shared by sign-in, sign-up and password recovery (#224).
     *
     * Each limiter counts its own ceiling, because Laravel prefixes every limit's
     * key with its limiter's name.
     */
    private function accountCeiling(Request $request): Limit
    {
        return Limit::perMinute((int) config('throttle.account_per_ip_per_minute'))->by('account-ceiling:'.$request->ip());
    }

    /**
     * The address a budget is keyed on, in the form User stores it (#225), so
     * "Aicha@Mail.com" and "aicha@mail.com" share one budget. The throttle runs
     * before the form request normalises the input.
     */
    private function accountEmail(Request $request): string
    {
        return Str::lower(trim((string) $request->input('email')));
    }

    /**
     * One visitor's budget, under the per-IP ceiling (Phase C1, spec §1).
     *
     * A whole LAN, or thousands of phones behind a carrier-grade NAT, can share
     * one public IP, so a guest is limited per device rather than per address.
     * The ceiling still stops a client that drops cookies, which would
     * otherwise get a fresh device id, and a fresh budget, on every request.
     *
     * ThrottleRequests stamps the X-RateLimit-* headers of whichever limit has
     * the fewest attempts remaining, so they describe the visitor's own budget
     * until the ceiling is the closer one.
     *
     * @return list<Limit>
     */
    private function visitorLimits(Request $request, int $perMinute): array
    {
        return [
            Limit::perMinute((int) config('throttle.per_ip_per_minute'))->by('ceiling:'.$request->ip()),
            Limit::perMinute($perMinute)->by($this->visitorKey($request)),
        ];
    }

    /**
     * Who the visitor is, for rate limiting: the signed-in user, else the
     * device the Nuxt server vouches for, else the address.
     *
     * X-Device-Id is believed only from a trusted proxy (TRUSTED_PROXIES), and
     * only as a UUID. Anything else falls back to the address, so a caller can
     * mint budgets neither by inventing ids nor by sending garbage.
     */
    private function visitorKey(Request $request): string
    {
        $user = $request->user();

        if ($user !== null) {
            return 'user:'.$user->getAuthIdentifier();
        }

        $device = $request->header('X-Device-Id');

        if ($request->isFromTrustedProxy() && is_string($device) && Str::isUuid($device)) {
            return 'device:'.Str::lower($device);
        }

        return 'guest:'.$request->ip();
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
