<?php

declare(strict_types=1);

use Database\Seeders\CountryCurrencyGatewaySeeder;
use Database\Seeders\CountrySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\NotificationTypeSeeder;
use Database\Seeders\PaymentGatewaySeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\PromotionalCampaignSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    ]);
})->in('Feature');
