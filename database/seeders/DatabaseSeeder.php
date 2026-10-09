<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // WithoutModelEvents intentionally NOT used: the HasUuid trait relies on
    // the model `creating` event to populate the uuid column, which is NOT NULL.
    // Disabling events here would cause every Model::updateOrCreate(...) seeder
    // call to fail with a not-null violation on uuid.

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PropertyTypeSeeder::class,
            LocationSeeder::class,
            AmenityCategorySeeder::class,
            AmenitySeeder::class,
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
    }
}
