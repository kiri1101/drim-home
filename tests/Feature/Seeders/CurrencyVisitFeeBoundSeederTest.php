<?php

declare(strict_types=1);

use App\Models\Currency;
use App\Models\CurrencyVisitFeeBound;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\CurrencyVisitFeeBoundSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

describe('CurrencyVisitFeeBoundSeeder', function () {
    it('seeds XAF bounds: 1000 / 10000 / 3000', function () {
        $this->seed(CurrencyVisitFeeBoundSeeder::class);

        $xaf = Currency::where('iso_code', 'XAF')->first();
        $bounds = CurrencyVisitFeeBound::where('currency_id', $xaf->id)->first();

        expect($bounds)->not->toBeNull()
            ->and((float) $bounds->min_fee)->toBe(1000.0)
            ->and((float) $bounds->max_fee)->toBe(10000.0)
            ->and((float) $bounds->default_fee)->toBe(3000.0);
    });

    it('is idempotent', function () {
        $this->seed(CurrencyVisitFeeBoundSeeder::class);
        $this->seed(CurrencyVisitFeeBoundSeeder::class);

        expect(CurrencyVisitFeeBound::count())->toBe(1);
    });
});
