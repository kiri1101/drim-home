<?php

declare(strict_types=1);

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\Payment\PaymentInitializationException;
use App\Models\Country;
use App\Models\Currency;
use App\Models\User;
use App\Services\Payment\Data\PaymentIntent;
use App\Services\Payment\Data\PaymentVerification;
use App\Services\Payment\PaymentProviderFactory;
use App\Services\Payment\Providers\CinetPayProvider;
use App\Services\Payment\Providers\PayUnitProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);

    config([
        'payment.providers.payunit.base_url' => 'https://gateway.payunit.net',
        'payment.providers.payunit.mode' => 'test',
        'payment.providers.payunit.api_user' => 'test-user',
        'payment.providers.payunit.api_password' => 'test-password',
        'payment.providers.payunit.application_token' => 'test-token',
    ]);
});

function payunit(): PayUnitProvider
{
    return app(PayUnitProvider::class);
}

function payunitStatus(array $data): array
{
    return ['status' => 'SUCCESS', 'statusCode' => 200, 'message' => 'ok', 'data' => array_merge([
        'transaction_amount' => null,
        'transaction_status' => 'SUCCESS',
        'transaction_id' => 'DH-TEST',
        'transaction_currency' => 'XAF',
        'transaction_gateway' => null,
    ], $data)];
}

it('does not treat an initialised-but-unpaid transaction as complete', function () {
    Http::fake(['*/paymentstatus/*' => Http::response(payunitStatus([
        'transaction_status' => 'SUCCESS',
        'transaction_amount' => null,
        'transaction_gateway' => null,
    ]), 200)]);

    expect(payunit()->verify('DH-TEST')->status)->toBe(PaymentStatus::PENDING);
});

it('treats a paid transaction as complete once amount and gateway are reported', function () {
    Http::fake(['*/paymentstatus/*' => Http::response(payunitStatus([
        'transaction_status' => 'SUCCESS',
        'transaction_amount' => '5000.00',
        'transaction_gateway' => 'CM_MTNMOMO',
    ]), 200)]);

    $verification = payunit()->verify('DH-TEST');

    expect($verification->status)->toBe(PaymentStatus::COMPLETED)
        ->and($verification->method)->toBe(PaymentMethod::MTN_MOMO)
        ->and($verification->isSettled('5000.00'))->toBeTrue();
});

it('refuses to settle when the amount does not match what was charged', function () {
    $verification = new PaymentVerification(
        status: PaymentStatus::COMPLETED,
        amount: '100.00',
        gateway: 'CM_ORANGE',
    );

    expect($verification->isSettled('5000.00'))->toBeFalse()
        ->and($verification->isSettled('100.00'))->toBeTrue();
});

it('refuses to settle when the provider reports no amount at all', function () {
    $verification = new PaymentVerification(status: PaymentStatus::COMPLETED, amount: null);

    expect($verification->isSettled('5000.00'))->toBeFalse();
});

it('maps the failure statuses PayUnit documents', function (string $reported, PaymentStatus $expected) {
    Http::fake(['*/paymentstatus/*' => Http::response(payunitStatus([
        'transaction_status' => $reported,
    ]), 200)]);

    expect(payunit()->verify('DH-TEST')->status)->toBe($expected);
})->with([
    ['FAILED', PaymentStatus::FAILED],
    ['CANCELLED', PaymentStatus::CANCELLED],
    ['PENDING', PaymentStatus::PENDING],
    ['SOMETHING_NEW', PaymentStatus::PENDING],
]);

it('maps PayUnit gateway codes onto payment methods', function (string $gateway, ?PaymentMethod $expected) {
    Http::fake(['*/paymentstatus/*' => Http::response(payunitStatus([
        'transaction_status' => 'SUCCESS',
        'transaction_amount' => '100.00',
        'transaction_gateway' => $gateway,
    ]), 200)]);

    expect(payunit()->verify('DH-TEST')->method)->toBe($expected);
})->with([
    ['CM_MTNMOMO', PaymentMethod::MTN_MOMO],
    ['CM_ORANGE', PaymentMethod::ORANGE_MONEY],
    ['WORLD_VISA', PaymentMethod::VISA],
    ['SOME_NEW_WALLET', null],
]);

it('sends the credentials PayUnit requires and returns the hosted url', function () {
    Http::fake(['*/api/gateway/initialize' => Http::response([
        'status' => 'SUCCESS',
        'data' => ['t_id' => 'abc', 'transaction_url' => 'https://pay.payunit.net/#/hostedPayment/payment?t_id=abc'],
    ], 200)]);

    $redirect = payunit()->initialize(paymentIntent());

    expect($redirect->url)->toContain('pay.payunit.net');

    Http::assertSent(function ($request): bool {
        return $request->hasHeader('x-api-key', 'test-token')
            && $request->hasHeader('mode', 'test')
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('test-user:test-password'))
            && $request['currency'] === 'XAF'
            && $request['payment_country'] === 'CM';
    });
});

it('fails loudly when initialization returns no hosted url', function () {
    Http::fake(['*/api/gateway/initialize' => Http::response(['status' => 'FAILED'], 200)]);

    expect(fn () => payunit()->initialize(paymentIntent()))
        ->toThrow(PaymentInitializationException::class);
});

it('takes only the reference from a callback body', function () {
    $provider = payunit();

    expect($provider->referenceFromCallback([
        'transaction_id' => 'DH-REAL',
        'transaction_status' => 'SUCCESS',
        'transaction_amount' => '999999.00',
    ]))->toBe('DH-REAL');

    expect($provider->referenceFromCallback(['nothing' => 'useful']))->toBeNull();
});

it('resolves a driver for every registered gateway code', function () {
    $factory = app(PaymentProviderFactory::class);

    expect($factory->make('cinetpay'))->toBeInstanceOf(CinetPayProvider::class)
        ->and($factory->make('payunit'))->toBeInstanceOf(PayUnitProvider::class);
});

it('refuses a gateway code with no driver behind it', function () {
    expect(fn () => app(PaymentProviderFactory::class)->make('flutterwave'))
        ->toThrow(RuntimeException::class);
});

function paymentIntent(): PaymentIntent
{
    $user = User::factory()->withRole('renter')->create();

    return new PaymentIntent(
        user: $user,
        country: Country::query()->where('iso_code', 'CM')->firstOrFail(),
        currency: Currency::query()->where('iso_code', 'XAF')->firstOrFail(),
        reference: 'DH-TEST',
        amount: '5000.00',
        description: 'Subscription: Agent Pro',
        returnUrl: 'https://drim-home-fo.test/subscriptions',
        notifyUrl: 'https://drim-home.test/api/v1/payments/webhook',
    );
}
