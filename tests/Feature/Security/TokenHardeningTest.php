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

// ── Audit finding SEC-14 (#26) — token hardening ──────────────────
//
// Tokens were minted with Sanctum's default wildcard abilities and no
// identifying prefix. The wildcard is a deliberate first-party choice (see the
// docblock on AuthService::issueToken); the missing prefix was not — without
// one, a token pasted into a public repo or a log looks like any other random
// string and no secret scanner can spot it.

/** Log in and return the plain-text token the client receives. */
$login = function (User $user): string {
    return test()->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'CorrectHorse1!',
    ])->assertSuccessful()->json('token');
};

it('prefixes issued access tokens so leaked credentials are scannable', function () use ($login) {
    $user = User::factory()->create(['password' => 'CorrectHorse1!']);

    $token = $login($user);

    // Sanctum's wire format is "<id>|<secret>"; the prefix lives on the secret.
    expect(config('sanctum.token_prefix'))->not->toBe('')
        ->and(Str::after($token, '|'))->toStartWith((string) config('sanctum.token_prefix'));
});

it('still authenticates a request made with a prefixed token', function () use ($login) {
    $user = User::factory()->create(['password' => 'CorrectHorse1!']);

    $token = $login($user);

    // The prefix is hashed into the stored digest, so a mismatch between mint
    // and lookup would break every authenticated request in the application.
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/auth/me')
        ->assertSuccessful()
        ->assertJsonPath('data.email', $user->email);
});

it('mints first-party tokens with an explicit wildcard ability', function () use ($login) {
    $user = User::factory()->create(['password' => 'CorrectHorse1!']);

    $login($user);

    // Pins the decision rather than the default: these are first-party SPA
    // tokens and are scoped by policies, not abilities. If a restricted or
    // integration token is ever introduced, this test should fail and force
    // the ability set to be reasoned about explicitly.
    expect($user->tokens()->sole()->abilities)->toBe(['*']);
});
