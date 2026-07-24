<?php

declare(strict_types=1);

use App\Enums\ProfileStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('lets an active account through authenticated routes', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/auth/me')
        ->assertOk();
});

it('blocks a suspended account from every authenticated route', function () {
    $user = User::factory()->create();
    $user->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();

    $this->actingAs($user)
        ->getJson('/api/v1/auth/me')
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_SUSPENDED');
});

it('blocks a suspended account even on the notifications endpoint', function () {
    $user = User::factory()->create();
    $user->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();

    $this->actingAs($user)
        ->getJson('/api/v1/notifications')
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_SUSPENDED');
});

it('exposes isSuspended on the user model', function () {
    $user = User::factory()->create();
    expect($user->isSuspended())->toBeFalse();

    $user->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();
    expect($user->fresh()->isSuspended())->toBeTrue();
});
