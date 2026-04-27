<?php

declare(strict_types=1);

use App\Models\Country;
use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Wallet\WalletService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('lazily creates a wallet for a user in the requested currency', function () {
    $user = User::factory()->create();
    $xaf = Currency::firstWhere('iso_code', 'XAF');

    $wallet = app(WalletService::class)->getOrCreateWallet($user, $xaf);

    expect($wallet)->toBeInstanceOf(Wallet::class)
        ->and($wallet->user_id)->toBe($user->id)
        ->and($wallet->currency_id)->toBe($xaf->id)
        ->and($wallet->balance)->toBe('0.00');

    // Idempotent — second call returns the same row, not a duplicate.
    $again = app(WalletService::class)->getOrCreateWallet($user, $xaf);
    expect($again->id)->toBe($wallet->id);
    expect($user->wallets()->count())->toBe(1);
});

it('lets a user hold one wallet per currency', function () {
    $user = User::factory()->create();

    $xaf = Currency::firstWhere('iso_code', 'XAF');
    Currency::where('iso_code', 'USD')->update(['is_active' => true]);
    $usd = Currency::firstWhere('iso_code', 'USD');

    $service = app(WalletService::class);
    $xafWallet = $service->getOrCreateWallet($user, $xaf);
    $usdWallet = $service->getOrCreateWallet($user, $usd);

    expect($xafWallet->id)->not->toBe($usdWallet->id)
        ->and($user->wallets()->count())->toBe(2)
        ->and($xafWallet->currency_id)->toBe($xaf->id)
        ->and($usdWallet->currency_id)->toBe($usd->id);
});

it('enforces unique (user_id, currency_id) at the DB level', function () {
    $user = User::factory()->create();
    $xaf = Currency::firstWhere('iso_code', 'XAF');

    Wallet::factory()->create(['user_id' => $user->id, 'currency_id' => $xaf->id]);

    expect(fn () => Wallet::factory()->create([
        'user_id' => $user->id,
        'currency_id' => $xaf->id,
    ]))->toThrow(QueryException::class);
});

it('resolves defaultWallet via the user profile country default currency', function () {
    $user = User::factory()->create();
    $xaf = Currency::firstWhere('iso_code', 'XAF');

    expect($user->defaultWallet())->toBeNull();

    $wallet = app(WalletService::class)->getOrCreateWallet($user, $xaf);

    expect($user->defaultWallet())->not->toBeNull()
        ->and($user->defaultWallet()->id)->toBe($wallet->id);
});

it('resolves defaultWallet for a user in a different country to that country currency', function () {
    // Activate USD for the test.
    Currency::where('iso_code', 'USD')->update(['is_active' => true]);
    $usd = Currency::firstWhere('iso_code', 'USD');

    // Create a non-CEMAC test country pinned to USD.
    $us = Country::create([
        'iso_code' => 'US',
        'name' => 'United States',
        'phone_prefix' => '+1',
        'default_currency_id' => $usd->id,
        'is_active' => true,
    ]);

    $user = User::factory()->inCountry($us)->create();

    $wallet = app(WalletService::class)->getOrCreateWallet($user, $usd);

    expect($user->defaultWallet()->id)->toBe($wallet->id);
});
