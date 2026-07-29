<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\ResetPasswordNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

// --- Requesting a link ---

it('sends a reset link', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])->assertOk();

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

it('answers identically for an address with no account', function () {
    // Otherwise this endpoint is a free account-existence oracle for anyone with
    // a list of emails — the same leak the login timing fix closed (SEC-9).
    Notification::fake();
    $user = User::factory()->create();

    $known = $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email]);
    $unknown = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'nobody@example.test']);

    expect($unknown->status())->toBe($known->status())
        ->and($unknown->json('message'))->toBe($known->json('message'));

    Notification::assertSentTimes(ResetPasswordNotification::class, 1);
});

// --- Completing a reset ---

it('resets the password with a valid token', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->postJson('/api/v1/auth/password/reset', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ])->assertOk();

    expect(Hash::check('a-brand-new-password', $user->fresh()->password))->toBeTrue();
});

it('consumes the token so a reset link cannot be replayed', function () {
    // The property that makes this flow different from the signed links used for
    // email verification: those are idempotent, this one grants account control.
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $payload = [
        'token' => $token,
        'email' => $user->email,
        'password' => 'first-new-password',
        'password_confirmation' => 'first-new-password',
    ];

    $this->postJson('/api/v1/auth/password/reset', $payload)->assertOk();

    $this->postJson('/api/v1/auth/password/reset', array_merge($payload, [
        'password' => 'second-new-password',
        'password_confirmation' => 'second-new-password',
    ]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'INVALID_RESET_TOKEN');

    expect(Hash::check('first-new-password', $user->fresh()->password))->toBeTrue();
});

it('rejects a forged token', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/password/reset', [
        'token' => 'not-a-real-token',
        'email' => $user->email,
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'INVALID_RESET_TOKEN');
});

it('signs every session out and warns the owner', function () {
    Notification::fake();
    $user = User::factory()->create();
    $user->createToken('Phone');
    $user->createToken('Laptop');

    $this->postJson('/api/v1/auth/password/reset', [
        'token' => Password::createToken($user),
        'email' => $user->email,
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ])->assertOk();

    expect($user->tokens()->count())->toBe(0);
    Notification::assertSentTo($user, PasswordChangedNotification::class);
});

// --- Setting a first password ---

it('lets a social account set its first password', function () {
    Notification::fake();
    $user = User::factory()->social()->create();

    expect($user->password)->toBeNull();

    $this->actingAs($user)->postJson('/api/v1/auth/password/set', [
        'password' => 'my-first-password',
        'password_confirmation' => 'my-first-password',
    ])->assertOk();

    expect(Hash::check('my-first-password', $user->fresh()->password))->toBeTrue();
    Notification::assertSentTo($user, PasswordChangedNotification::class);
});

it('refuses to overwrite an existing password', function () {
    // Without this the endpoint is a password change with no re-authentication —
    // a takeover primitive for anyone holding a stolen session.
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/auth/password/set', [
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'PASSWORD_ALREADY_SET');
});

// --- The gap this closes for #78 ---

it('unblocks an email change for a social account once it has a password', function () {
    Notification::fake();
    $user = User::factory()->social()->create();

    // Refused while there is nothing to re-authenticate against.
    $this->actingAs($user)
        ->postJson('/api/v1/auth/email/change', ['email' => 'new@example.test'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'EMAIL_CHANGE_REQUIRES_PASSWORD');

    $this->actingAs($user)->postJson('/api/v1/auth/password/set', [
        'password' => 'my-first-password',
        'password_confirmation' => 'my-first-password',
    ])->assertOk();

    $this->actingAs($user->fresh())
        ->postJson('/api/v1/auth/email/change', [
            'email' => 'new@example.test',
            'password' => 'my-first-password',
        ])
        ->assertStatus(202);

    expect($user->fresh()->pending_email)->toBe('new@example.test');
});
