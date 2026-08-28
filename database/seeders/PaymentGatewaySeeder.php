<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PaymentGateway;
use Illuminate\Database\Seeder;

class PaymentGatewaySeeder extends Seeder
{
    public function run(): void
    {
        /*
         * `is_active` is seeder-owned: there is no admin API for gateways, so
         * this is the single writer and updateOrCreate is correct here (the
         * #105 rule bites only where an admin can edit the same column).
         *
         * PayUnit ships **inactive**. A driver exists for it, but routing traffic
         * there is an operational decision, not a side effect of deploying: it
         * needs `is_active` flipped *and* the country_currency_gateway pivot
         * repointed. Two steps, both deliberate.
         */
        $gateways = [
            ['code' => 'cinetpay',    'name' => 'CinetPay',    'is_active' => true],
            ['code' => 'payunit',     'name' => 'PayUnit',     'is_active' => false],
            ['code' => 'flutterwave', 'name' => 'Flutterwave', 'is_active' => false],
            ['code' => 'paystack',    'name' => 'Paystack',    'is_active' => false],
        ];

        foreach ($gateways as $gateway) {
            PaymentGateway::updateOrCreate(
                ['code' => $gateway['code']],
                $gateway,
            );
        }
    }
}
