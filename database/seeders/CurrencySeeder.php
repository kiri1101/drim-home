<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        $currencies = [
            ['iso_code' => 'XAF', 'symbol' => 'FCFA', 'decimal_places' => 0, 'is_active' => true],
            ['iso_code' => 'XOF', 'symbol' => 'CFA',  'decimal_places' => 0, 'is_active' => false],
            ['iso_code' => 'NGN', 'symbol' => '₦',    'decimal_places' => 2, 'is_active' => false],
            ['iso_code' => 'USD', 'symbol' => '$',    'decimal_places' => 2, 'is_active' => false],
            ['iso_code' => 'EUR', 'symbol' => '€',    'decimal_places' => 2, 'is_active' => false],
        ];

        foreach ($currencies as $currency) {
            Currency::updateOrCreate(
                ['iso_code' => $currency['iso_code']],
                $currency,
            );
        }
    }
}
