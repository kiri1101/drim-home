<?php

declare(strict_types=1);

use App\Models\Country;
use App\Models\Currency;
use Database\Seeders\CountrySeeder;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
});

describe('CountrySeeder', function () {
    it('seeds the 6 CEMAC countries as active on XAF', function () {
        $this->seed(CountrySeeder::class);

        $cemac = ['CM', 'CF', 'TD', 'CG', 'GQ', 'GA'];
        $xaf = Currency::where('iso_code', 'XAF')->first();

        expect(Country::where('is_active', true)->pluck('iso_code')->sort()->values()->all())
            ->toBe(['CF', 'CG', 'CM', 'GA', 'GQ', 'TD']);

        foreach ($cemac as $iso) {
            $country = Country::where('iso_code', $iso)->first();

            expect($country)->not->toBeNull()
                ->and($country->default_currency_id)->toBe($xaf->id)
                ->and($country->phone_prefix)->toStartWith('+');
        }
    });

    it('throws if currency seeder has not run', function () {
        Currency::query()->delete();

        expect(fn () => $this->seed(CountrySeeder::class))
            ->toThrow(RuntimeException::class);
    });

    it('links each country to XAF via the country_currency pivot with is_default=true', function () {
        $this->seed(CountrySeeder::class);

        $cm = Country::where('iso_code', 'CM')->first();

        expect($cm->currencies)->toHaveCount(1)
            ->and($cm->currencies->first()->iso_code)->toBe('XAF')
            ->and((bool) $cm->currencies->first()->pivot->is_default)->toBeTrue();
    });

    it('is idempotent across multiple runs', function () {
        $this->seed(CountrySeeder::class);
        $this->seed(CountrySeeder::class);

        expect(Country::count())->toBe(6);
    });
});
