<?php

declare(strict_types=1);

use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('Wallet model', function () {
    it('has the correct fillable attributes', function () {
        $wallet = new Wallet;

        expect($wallet->getFillable())->toBe([
            'user_id',
            'currency_id',
            'balance',
        ]);
    });

    it('uses soft deletes', function () {
        $wallet = Wallet::factory()->create();

        $wallet->delete();

        expect($wallet->trashed())->toBeTrue();
        expect(Wallet::withTrashed()->find($wallet->id))->not->toBeNull();
        expect(Wallet::find($wallet->id))->toBeNull();
    });

    it('belongs to a user', function () {
        $wallet = Wallet::factory()->create();

        expect($wallet->user())->toBeInstanceOf(
            BelongsTo::class
        )
            ->and($wallet->user)->toBeInstanceOf(User::class);
    });

    it('casts balance to decimal', function () {
        $wallet = Wallet::factory()->withBalance(1500.50)->create();

        expect($wallet->balance)->toBe('1500.50');
    });

    it('casts is_frozen to boolean', function () {
        $wallet = Wallet::factory()->frozen()->create();

        expect($wallet->is_frozen)->toBeTrue()->toBeBool();
    });

    it('defaults balance to 0', function () {
        $wallet = Wallet::factory()->create();

        expect($wallet->balance)->toBe('0.00');
    });

    it('defaults currency to XAF', function () {
        $wallet = Wallet::factory()->create();

        expect($wallet->currency)->toBeInstanceOf(Currency::class)
            ->and($wallet->currency->iso_code)->toBe('XAF');
    });

    it('can be created with the factory', function () {
        $wallet = Wallet::factory()->create();

        expect($wallet)->toBeInstanceOf(Wallet::class)
            ->and($wallet->exists)->toBeTrue();
    });

    it('can use the withBalance factory state', function () {
        $wallet = Wallet::factory()->withBalance(5000.00)->create();

        expect($wallet->balance)->toBe('5000.00');
    });

    it('can use the frozen factory state', function () {
        $wallet = Wallet::factory()->frozen()->create();

        expect($wallet->is_frozen)->toBeTrue();
    });
});
