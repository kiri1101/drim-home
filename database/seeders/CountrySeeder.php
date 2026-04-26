<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Country;
use App\Models\Currency;
use Illuminate\Database\Seeder;
use RuntimeException;

class CountrySeeder extends Seeder
{
    public function run(): void
    {
        $xaf = Currency::where('iso_code', 'XAF')->first();

        if (! $xaf) {
            throw new RuntimeException('CurrencySeeder must run before CountrySeeder.');
        }

        // 6 CEMAC countries — all on XAF, all active at launch.
        $countries = [
            ['iso_code' => 'CM', 'name' => 'Cameroon',                 'phone_prefix' => '+237'],
            ['iso_code' => 'CF', 'name' => 'Central African Republic', 'phone_prefix' => '+236'],
            ['iso_code' => 'TD', 'name' => 'Chad',                     'phone_prefix' => '+235'],
            ['iso_code' => 'CG', 'name' => 'Republic of Congo',        'phone_prefix' => '+242'],
            ['iso_code' => 'GQ', 'name' => 'Equatorial Guinea',        'phone_prefix' => '+240'],
            ['iso_code' => 'GA', 'name' => 'Gabon',                    'phone_prefix' => '+241'],
        ];

        foreach ($countries as $country) {
            $model = Country::updateOrCreate(
                ['iso_code' => $country['iso_code']],
                [
                    ...$country,
                    'default_currency_id' => $xaf->id,
                    'is_active' => true,
                ],
            );

            // Pivot: link to XAF, mark default.
            $model->currencies()->syncWithoutDetaching([
                $xaf->id => ['is_default' => true],
            ]);
        }
    }
}
