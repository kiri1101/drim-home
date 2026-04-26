<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Country;
use App\Models\Currency;
use App\Models\PaymentGateway;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CountryCurrencyGatewaySeeder extends Seeder
{
    public function run(): void
    {
        $xaf = Currency::where('iso_code', 'XAF')->first();
        $cinetpay = PaymentGateway::where('code', 'cinetpay')->first();

        if (! $xaf || ! $cinetpay) {
            throw new RuntimeException('CurrencySeeder + PaymentGatewaySeeder must run before CountryCurrencyGatewaySeeder.');
        }

        $countries = Country::whereIn('iso_code', ['CM', 'CF', 'TD', 'CG', 'GQ', 'GA'])->get();

        foreach ($countries as $country) {
            DB::table('country_currency_gateway')->updateOrInsert(
                [
                    'country_id' => $country->id,
                    'currency_id' => $xaf->id,
                    'payment_gateway_id' => $cinetpay->id,
                ],
                [
                    'is_default' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }
}
