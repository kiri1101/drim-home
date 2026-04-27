<?php

declare(strict_types=1);

use App\Exceptions\Payment\NoGatewayConfiguredException;
use App\Models\Country;
use App\Models\Currency;
use App\Models\PaymentGateway;
use App\Services\Payment\PaymentGatewayResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('resolves cinetpay for the (CM, XAF) tuple', function () {
    $cm = Country::firstWhere('iso_code', 'CM');
    $xaf = Currency::firstWhere('iso_code', 'XAF');

    $gateway = app(PaymentGatewayResolver::class)->resolve($cm, $xaf);

    expect($gateway->code)->toBe('cinetpay')
        ->and($gateway->is_active)->toBeTrue();
});

it('resolves cinetpay for every CEMAC country on XAF', function () {
    $xaf = Currency::firstWhere('iso_code', 'XAF');
    $resolver = app(PaymentGatewayResolver::class);

    foreach (['CM', 'CF', 'TD', 'CG', 'GQ', 'GA'] as $iso) {
        $country = Country::firstWhere('iso_code', $iso);
        expect($resolver->resolve($country, $xaf)->code)->toBe('cinetpay');
    }
});

it('throws NoGatewayConfiguredException when no triple matches', function () {
    Currency::where('iso_code', 'USD')->update(['is_active' => true]);
    $usd = Currency::firstWhere('iso_code', 'USD');

    $us = Country::create([
        'iso_code' => 'US',
        'name' => 'United States',
        'phone_prefix' => '+1',
        'default_currency_id' => $usd->id,
        'is_active' => true,
    ]);

    expect(fn () => app(PaymentGatewayResolver::class)->resolve($us, $usd))
        ->toThrow(NoGatewayConfiguredException::class);
});

it('throws NoGatewayConfiguredException when the tuple exists but the gateway is inactive', function () {
    // Flutterwave is seeded inactive — wire a (CM, XAF, flutterwave) row to confirm the
    // resolver rejects it even though the pivot row exists.
    $cm = Country::firstWhere('iso_code', 'CM');
    $xaf = Currency::firstWhere('iso_code', 'XAF');
    $flutter = PaymentGateway::firstWhere('code', 'flutterwave');

    // Replace the active cinetpay pivot for CM+XAF with the inactive flutterwave one.
    DB::table('country_currency_gateway')
        ->where('country_id', $cm->id)
        ->where('currency_id', $xaf->id)
        ->delete();

    DB::table('country_currency_gateway')->insert([
        'country_id' => $cm->id,
        'currency_id' => $xaf->id,
        'payment_gateway_id' => $flutter->id,
        'is_default' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(PaymentGatewayResolver::class)->resolve($cm, $xaf))
        ->toThrow(NoGatewayConfiguredException::class);
});
