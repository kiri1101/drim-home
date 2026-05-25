<?php

declare(strict_types=1);

use App\Services\Setting\PlatformSettingService;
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
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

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

    // The array cache store persists across tests in a process; drop the
    // platform-settings cache so each test reads from its freshly seeded state
    // rather than an override a prior test may have written.
    Cache::forget(PlatformSettingService::CACHE_KEY);
})->in('Feature');
