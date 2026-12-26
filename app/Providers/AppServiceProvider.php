<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Resources\V1\AdminUserResource;
use App\Http\Resources\V1\CampaignResource;
use App\Http\Resources\V1\GrantResource;
use App\Http\Resources\V1\NotificationResource;
use App\Http\Resources\V1\PublicAgentResource;
use App\Http\Resources\V1\PublicPlanResource;
use App\Http\Resources\V1\PublicUserResource;
use App\Http\Resources\V1\SessionResource;
use App\Models\Plan;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use App\Services\Auth\TrustedDevice;
use App\Services\Listing\CatalogueCache;
use App\Services\Media\ImageProcessor;
use App\Services\Media\InterventionImageProcessor;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Subscription\FeatureGateService;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Helpers\JsonResourceHelper;
use Dedoc\Scramble\Support\Type\ObjectType;
use GeoIp2\Database\Reader;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Minishlink\WebPush\WebPush;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->closeApiDocsInProduction();

        $this->app->singleton(FeatureGateService::class);

        $this->app->singleton(CatalogueCache::class);

        $this->app->scoped(NotificationTypeRegistry::class);

        $this->app->singleton(ImageProcessor::class, fn (): ImageProcessor => new InterventionImageProcessor);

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

    public function boot(): void
    {
        $this->configureApiDocs();
        $this->configureRateLimiting();
        $this->configureRouteBindings();
        $this->assertVerificationPepperConfigured();
        $this->assertGeoIpConfigured();
    }

    private function configureRouteBindings(): void
    {
        Route::bind('promotion', fn (string $id): PromotionalCampaign => PromotionalCampaign::query()->promotions()
            ->where('uuid', Str::isUuid($id) ? $id : null)->firstOrFail());
        Route::bind('campaign', fn (string $id): PromotionalCampaign => PromotionalCampaign::query()->automaticOffers()
            ->where('uuid', Str::isUuid($id) ? $id : null)->firstOrFail());
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): array => $this->visitorLimits($request, (int) config('throttle.api_per_minute')));

        RateLimiter::for('own-media', fn (Request $request): array => $this->visitorLimits($request, (int) config('throttle.own_media_per_minute')));

        RateLimiter::for('public', fn (Request $request): array => $this->visitorLimits($request, (int) config('throttle.public_per_minute')));

        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute((int) config('throttle.sensitive_per_minute'))->by((string) ($request->user()?->id ?? $request->ip())));

        RateLimiter::for('webhook', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));

        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by($this->accountEmail($request).'|'.$this->visitorKey($request)),
            Limit::perMinute(20)->by($this->visitorKey($request)),
            $this->accountCeiling($request),
        ]);

        RateLimiter::for('register', fn (Request $request): array => [
            Limit::perMinute(5)->by($this->visitorKey($request)),
            $this->accountCeiling($request),
        ]);

        RateLimiter::for('password-reset', fn (Request $request): array => [
            Limit::perMinute(3)->by($this->accountEmail($request).'|password-reset'),
            Limit::perMinute(10)->by($this->visitorKey($request)),
            $this->accountCeiling($request),
        ]);

        RateLimiter::for('emailed-link', fn (Request $request): array => [
            Limit::perMinute((int) config('throttle.emailed_link_per_minute'))->by('account:'.$request->route('id').'|'.$this->visitorKey($request)),
            $this->accountCeiling($request),
        ]);

        RateLimiter::for('two-factor', fn (Request $request): array => [
            Limit::perMinute((int) config('throttle.two_factor_per_minute'))->by('minute:'.$request->user()->id),
            Limit::perHour((int) config('throttle.two_factor_per_hour'))->by('hour:'.$request->user()->id),
        ]);

        RateLimiter::for('social', fn (Request $request): array => [
            Limit::perMinute((int) config('throttle.social_per_minute'))->by($this->visitorKey($request)),
            $this->accountCeiling($request),
        ]);
    }

    private function accountCeiling(Request $request): Limit
    {
        return Limit::perMinute((int) config('throttle.account_per_ip_per_minute'))->by('account-ceiling:'.$request->ip());
    }

    private function accountEmail(Request $request): string
    {
        return Str::lower(trim((string) $request->input('email')));
    }

    private function visitorLimits(Request $request, int $perMinute): array
    {
        return [
            Limit::perMinute((int) config('throttle.per_ip_per_minute'))->by('ceiling:'.$request->ip()),
            Limit::perMinute($perMinute)->by($this->visitorKey($request)),
        ];
    }

    private function visitorKey(Request $request): string
    {
        $user = $request->user();

        if ($user !== null) {
            return 'user:'.$user->getAuthIdentifier();
        }

        $device = TrustedDevice::idFrom($request);

        return $device !== null ? "device:{$device}" : 'guest:'.$request->ip();
    }

    private function assertVerificationPepperConfigured(): void
    {
        if ($this->app->environment('local', 'testing')) {
            return;
        }

        if ((string) config('verification.hash_pepper') === '') {
            throw new \RuntimeException('VERIFICATION_HASH_PEPPER must be set in non-local environments.');
        }
    }

    private function assertGeoIpConfigured(): void
    {
        if ($this->app->environment('local', 'testing')) {
            return;
        }

        if ((string) config('geoip.license_key') === '') {
            throw new \RuntimeException('MAXMIND_LICENSE_KEY must be set in non-local environments.');
        }
    }

    private function closeApiDocsInProduction(): void
    {
        if ($this->app->environment('production') && class_exists(Scramble::class)) {
            Scramble::ignoreDefaultRoutes();
        }
    }

    private function configureApiDocs(): void
    {
        if (! class_exists(Scramble::class)) {
            return;
        }

        if ($this->app->environment('production')) {
            return;
        }

        JsonResourceHelper::$jsonResourcesModelTypesCache = $this->documentedResourceModels();

        Scramble::afterOpenApiGenerated(function (OpenApi $openApi) {
            $openApi->secure(
                SecurityScheme::http('bearer', 'sanctum')
                    ->setDescription('Sanctum bearer token obtained via /api/v1/auth/login or /api/v1/auth/register')
            );
        });

        Gate::define('viewApiDocs', function ($user = null) {
            if ($this->app->environment('local', 'testing')) {
                return true;
            }

            return $user?->hasRole('admin') ?? false;
        });
    }

    private function documentedResourceModels(): array
    {
        $models = [
            AdminUserResource::class => User::class,
            CampaignResource::class => PromotionalCampaign::class,
            GrantResource::class => UserGrant::class,
            NotificationResource::class => DatabaseNotification::class,
            PublicAgentResource::class => User::class,
            PublicPlanResource::class => Plan::class,
            PublicUserResource::class => User::class,
            SessionResource::class => PersonalAccessToken::class,
        ];

        foreach (glob(app_path('Http/Resources/V1/*Resource.php')) ?: [] as $file) {
            $model = basename($file, 'Resource.php');

            if (is_file(app_path("Models/{$model}.php"))) {
                $models["App\\Http\\Resources\\V1\\{$model}Resource"] ??= "App\\Models\\{$model}";
            }
        }

        return array_map(fn (string $model): ObjectType => new ObjectType($model), $models);
    }
}
