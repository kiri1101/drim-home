<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

$login = function (User $user): string {
    return test()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'CorrectHorse1!',
    ])->assertSuccessful()->json('token');
};

it('prefixes issued access tokens so leaked credentials are scannable', function () use ($login) {
    $user = User::factory()->create(['password' => 'CorrectHorse1!']);

    $token = $login($user);

    expect(config('sanctum.token_prefix'))->not->toBe('')
        ->and(Str::after($token, '|'))->toStartWith((string) config('sanctum.token_prefix'));
});

it('still authenticates a request made with a prefixed token', function () use ($login) {
    $user = User::factory()->create(['password' => 'CorrectHorse1!']);

    $token = $login($user);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/auth/me')
        ->assertSuccessful()
        ->assertJsonPath('data.email', $user->email);
});

it('mints first-party tokens with an explicit wildcard ability', function () use ($login) {
    $user = User::factory()->create(['password' => 'CorrectHorse1!']);

    $login($user);

    expect($user->tokens()->sole()->abilities)->toBe(['*']);
});
