<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PaymentGateway;
use Illuminate\Database\Seeder;

class PaymentGatewaySeeder extends Seeder
{
    public function run(): void
    {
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
