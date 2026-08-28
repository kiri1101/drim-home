<?php

declare(strict_types=1);

use App\Models\PaymentGateway;
use Database\Seeders\PaymentGatewaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('PaymentGatewaySeeder', function () {
    it('seeds CinetPay as the only active gateway', function () {
        $this->seed(PaymentGatewaySeeder::class);

        $cinetpay = PaymentGateway::where('code', 'cinetpay')->first();

        expect($cinetpay)->not->toBeNull()
            ->and($cinetpay->is_active)->toBeTrue()
            ->and(PaymentGateway::where('is_active', true)->count())->toBe(1);
    });

    it('seeds Flutterwave and Paystack as inactive placeholders', function () {
        $this->seed(PaymentGatewaySeeder::class);

        expect(PaymentGateway::where('code', 'flutterwave')->where('is_active', false)->exists())->toBeTrue()
            ->and(PaymentGateway::where('code', 'paystack')->where('is_active', false)->exists())->toBeTrue();
    });

    it('seeds PayUnit present but inactive', function () {
        // A driver exists for PayUnit, but routing traffic there is an
        // operational decision rather than a deploy side effect: it needs
        // is_active flipped *and* the country_currency_gateway pivot repointed.
        $this->seed(PaymentGatewaySeeder::class);

        expect(PaymentGateway::where('code', 'payunit')->where('is_active', false)->exists())->toBeTrue();
    });

    it('is idempotent', function () {
        $this->seed(PaymentGatewaySeeder::class);
        $this->seed(PaymentGatewaySeeder::class);

        expect(PaymentGateway::count())->toBe(4);
    });
});
