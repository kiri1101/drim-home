<?php

declare(strict_types=1);

use Database\Seeders\CountryCurrencyGatewaySeeder;
use Database\Seeders\CountrySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\PaymentGatewaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
    $this->seed(CountrySeeder::class);
    $this->seed(PaymentGatewaySeeder::class);
});

describe('CountryCurrencyGatewaySeeder', function () {
    it('routes all 6 CEMAC countries to CinetPay on XAF', function () {
        $this->seed(CountryCurrencyGatewaySeeder::class);

        expect(DB::table('country_currency_gateway')->count())->toBe(6)
            ->and(DB::table('country_currency_gateway')->where('is_default', true)->count())->toBe(6);
    });

    it('is idempotent', function () {
        $this->seed(CountryCurrencyGatewaySeeder::class);
        $this->seed(CountryCurrencyGatewaySeeder::class);

        expect(DB::table('country_currency_gateway')->count())->toBe(6);
    });
});
