<?php

declare(strict_types=1);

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
