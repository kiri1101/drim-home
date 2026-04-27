<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

describe('User model', function () {
    it('has the correct fillable attributes', function () {
        $user = new User;

        expect($user->getFillable())->toBe([
            'first_name',
            'last_name',
            'email',
            'phone',
            'phone_code',
            'password',
            'phone_verified_at',
            'social_provider',
            'social_provider_id',
        ]);
    });

    it('uses soft deletes', function () {
        $user = User::factory()->create();

        $user->delete();

        expect($user->trashed())->toBeTrue();
        expect(User::withTrashed()->find($user->id))->not->toBeNull();
        expect(User::find($user->id))->toBeNull();
    });

    it('belongs to many roles', function () {
        $user = User::factory()->create();

        expect($user->roles())->toBeInstanceOf(
            BelongsToMany::class
        );
    });

    it('has many wallets — one per currency', function () {
        $user = User::factory()->create();

        expect($user->wallets())->toBeInstanceOf(
            HasMany::class
        );
    });

    it('has one profile', function () {
        $user = User::factory()->create();

        expect($user->profile())->toBeInstanceOf(
            HasOne::class
        );
    });

    it('can check if it has a role using hasRole', function () {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('renter');

        expect($user->hasRole('renter'))->toBeTrue()
            ->and($user->hasRole('admin'))->toBeFalse();
    });

    it('can assign a role using assignRole', function () {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('agent');

        expect($user->roles)->toHaveCount(1)
            ->and($user->roles->first()->name)->toBe('agent');
    });

    it('does not duplicate role assignment', function () {
        $this->seed(RoleSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('renter');
        $user->assignRole('renter');

        expect($user->roles)->toHaveCount(1);
    });

    it('can be created as a social login user without password', function () {
        $user = User::factory()->social()->create();

        expect($user->password)->toBeNull()
            ->and($user->social_provider)->toBe(SocialProvider::Google)
            ->and($user->social_provider_id)->not->toBeNull();
    });

    it('casts phone_verified_at to datetime', function () {
        $user = User::factory()->phoneVerified()->create();

        expect($user->phone_verified_at)->toBeInstanceOf(
            Carbon::class
        );
    });

    it('hides password and remember_token', function () {
        $user = User::factory()->create();
        $array = $user->toArray();

        expect($array)->not->toHaveKey('password')
            ->and($array)->not->toHaveKey('remember_token');
    });
});
