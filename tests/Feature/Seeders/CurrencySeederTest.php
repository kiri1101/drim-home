<?php

declare(strict_types=1);

use App\Models\Currency;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('CurrencySeeder', function () {
    it('seeds XAF as the only active currency', function () {
        $this->seed(CurrencySeeder::class);

        expect(Currency::where('is_active', true)->count())->toBe(1);

        $xaf = Currency::where('iso_code', 'XAF')->first();

        expect($xaf->is_active)->toBeTrue()
            ->and($xaf->symbol)->toBe('FCFA')
            ->and($xaf->decimal_places)->toBe(0);
    });

    it('seeds NGN, USD, EUR, XOF as inactive', function () {
        $this->seed(CurrencySeeder::class);

        expect(Currency::whereIn('iso_code', ['NGN', 'USD', 'EUR', 'XOF'])->where('is_active', false)->count())->toBe(4);
    });

    it('is idempotent across multiple runs', function () {
        $this->seed(CurrencySeeder::class);
        $this->seed(CurrencySeeder::class);

        expect(Currency::count())->toBe(5);
    });

    it('populates uuid on every row', function () {
        $this->seed(CurrencySeeder::class);

        expect(Currency::whereNull('uuid')->count())->toBe(0);
    });
});
