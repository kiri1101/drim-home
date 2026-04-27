<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

describe('UserFactory', function () {
    it('creates a valid user with email_verified_at set by default', function () {
        $user = User::factory()->create();

        expect($user->exists)->toBeTrue()
            ->and($user->first_name)->toBeString()
            ->and($user->last_name)->toBeString()
            ->and($user->email)->toBeString()
            ->and($user->email_verified_at)->not->toBeNull();
    });

    it('creates an unverified user with unverified state', function () {
        $user = User::factory()->unverified()->create();

        expect($user->email_verified_at)->toBeNull();
    });

    it('creates a phone-verified user with phoneVerified state', function () {
        $user = User::factory()->phoneVerified()->create();

        expect($user->phone_verified_at)->not->toBeNull()
            ->and($user->phone_verified_at)->toBeInstanceOf(
                Carbon::class
            );
    });

    it('creates a social login user without password using social state', function () {
        $user = User::factory()->social()->create();

        expect($user->password)->toBeNull()
            ->and($user->social_provider)->toBe(SocialProvider::Google)
            ->and($user->social_provider_id)->not->toBeNull();
    });

    it('creates a social login user with a custom provider', function () {
        $user = User::factory()->social('facebook')->create();

        expect($user->social_provider)->toBe(SocialProvider::Facebook);
    });

    it('assigns the given role using withRole state', function () {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->withRole('agent')->create();

        expect($user->hasRole('agent'))->toBeTrue()
            ->and($user->roles)->toHaveCount(1);
    });

    it('creates a wallet for the user using withWallet state', function () {
        $user = User::factory()->withWallet()->create();
        $wallet = $user->wallets()->first();

        expect($wallet)->not->toBeNull()
            ->and($wallet)->toBeInstanceOf(Wallet::class)
            ->and($wallet->balance)->toBe('0.00');
    });

    it('creates a wallet with a custom balance using withWallet state', function () {
        $user = User::factory()->withWallet(25000.00)->create();
        $wallet = $user->wallets()->first();

        expect($wallet->balance)->toBe('25000.00');
    });
});
