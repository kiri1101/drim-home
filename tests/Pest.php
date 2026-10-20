<?php

declare(strict_types=1);

use App\Services\Media\ImageProcessor;
use Database\Seeders\CountryCurrencyGatewaySeeder;
use Database\Seeders\CountrySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\NotificationTypeSeeder;
use Database\Seeders\PaymentGatewaySeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\PromotionalCampaignSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

/**
 * Every index definition on a table, as PostgreSQL reports it — e.g.
 * "CREATE INDEX foo ON public.bar USING btree (a, b)".
 *
 * Shared because the Wave 3 audit findings each pin an index by column order,
 * which is the part a later migration can silently break.
 *
 * @return list<string>
 */
function indexDefinitionsFor(string $table): array
{
    return array_map(
        fn (object $row): string => $row->indexdef,
        DB::select('SELECT indexdef FROM pg_indexes WHERE tablename = ?', [$table]),
    );
}

/**
 * Binds an image processor that reads real dimensions but encodes nothing,
 * for tests about which variants are written rather than how (Phase C1).
 */
function fakeImageProcessor(): void
{
    app()->instance(ImageProcessor::class, new class implements ImageProcessor
    {
        public function dimensions(string $path): array
        {
            [$width, $height] = getimagesize($path) ?: [0, 0];

            return ['width' => $width, 'height' => $height];
        }

        public function encode(string $path, int $width, string $format, int $quality): string
        {
            return "{$format}@{$width}";
        }

        public function stripMetadata(string $path, int $quality): string
        {
            return 'original';
        }
    });
}

/**
 * A valid renter sign-up for an address, as the client sends it (Phase C2).
 *
 * @return array<string, string>
 */
function registrationFor(string $email): array
{
    return ['first_name' => 'Aïcha', 'last_name' => 'Mbarga', 'email' => $email,
        'password' => 'Password123!', 'password_confirmation' => 'Password123!'];
}

/*
 * Auto-seed reference data (currencies, countries, payment gateways) before
 * every Feature test that opts into RefreshDatabase.
 *
 * Why: factories for Profile, MarketActivity, Visit look up rows in those tables
 * (e.g. Currency::firstWhere('iso_code', 'XAF')); without seeding, factory-driven
 * tests fail with FK violations. Seeders are idempotent (updateOrCreate-based).
 */
pest()->beforeEach(function () {
    $usesRefreshDatabase = in_array(
        RefreshDatabase::class,
        class_uses_recursive(static::class),
        true,
    );

    if (! $usesRefreshDatabase) {
        return;
    }

    $this->seed([
        CurrencySeeder::class,
        CountrySeeder::class,
        PaymentGatewaySeeder::class,
        CountryCurrencyGatewaySeeder::class,
        FeatureSeeder::class,
        PlanSeeder::class,
        PromotionalCampaignSeeder::class,
        NotificationTypeSeeder::class,
        PlatformSettingSeeder::class,
    ]);

    // The array cache store persists across tests in a process. Flush it so each
    // test starts clean: platform settings are re-read from their freshly seeded
    // state (not an override a prior test wrote), and rate-limiter counters reset
    // — otherwise `throttle:` hits keyed by the auto-incremented (and per-test
    // reset) user id would accumulate across tests and trip spurious 429s.
    Cache::flush();
})->in('Feature');
