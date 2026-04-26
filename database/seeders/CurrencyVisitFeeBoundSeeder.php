<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\CurrencyVisitFeeBound;
use Illuminate\Database\Seeder;
use RuntimeException;

class CurrencyVisitFeeBoundSeeder extends Seeder
{
    public function run(): void
    {
        $bounds = [
            'XAF' => ['min_fee' => 1000, 'max_fee' => 10000, 'default_fee' => 3000],
        ];

        foreach ($bounds as $iso => $values) {
            $currency = Currency::where('iso_code', $iso)->first();

            if (! $currency) {
                throw new RuntimeException("Currency {$iso} must be seeded before its fee bounds.");
            }

            CurrencyVisitFeeBound::updateOrCreate(
                ['currency_id' => $currency->id],
                $values,
            );
        }
    }
}
