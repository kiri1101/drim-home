<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

$assertComparedAgainstRealHash = function () {
    Hash::shouldHaveReceived('check')
        ->once()
        ->withArgs(fn ($plain, $hash) => is_string($hash) && str_starts_with($hash, '$2y$'));
};

it('compares against a real hash even when the email does not exist', function () use ($assertComparedAgainstRealHash) {
    Hash::spy();

    $this->postJson('/api/v1/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'whatever',
    ]);

    $assertComparedAgainstRealHash();
});

it('compares against a real hash for a social-only account with no password', function () use ($assertComparedAgainstRealHash) {
    User::factory()->create(['email' => 'social@example.com', 'password' => null]);

    Hash::spy();

    $this->postJson('/api/v1/auth/login', [
        'email' => 'social@example.com',
        'password' => 'whatever',
    ]);

    $assertComparedAgainstRealHash();
});

it('returns an identical response for an unknown email and a wrong password', function () {
    User::factory()->create(['email' => 'real@example.com', 'password' => 'CorrectHorse1!']);

    $unknown = $this->postJson('/api/v1/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'WrongPassword1!',
    ]);

    $wrongPassword = $this->postJson('/api/v1/auth/login', [
        'email' => 'real@example.com',
        'password' => 'WrongPassword1!',
    ]);

    expect($unknown->status())->toBe($wrongPassword->status())
        ->and($unknown->json())->toEqual($wrongPassword->json());
});

it('throttles repeated login attempts for the same email and IP', function () {
    User::factory()->create(['email' => 'target@example.com', 'password' => 'CorrectHorse1!']);

    foreach (range(1, 5) as $ignored) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'target@example.com',
            'password' => 'WrongPassword1!',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => 'target@example.com',
        'password' => 'WrongPassword1!',
    ])->assertStatus(429);
});

it('counts failed logins per account across different source IPs', function () {
    User::factory()->create(['email' => 'victim@example.com', 'password' => 'CorrectHorse1!']);

    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])
            ->postJson('/api/v1/auth/login', [
                'email' => 'victim@example.com',
                'password' => 'WrongPassword1!',
            ])->assertUnprocessable();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.200'])
        ->postJson('/api/v1/auth/login', [
            'email' => 'victim@example.com',
            'password' => 'WrongPassword1!',
        ])->assertStatus(429);
});

it('does not let one account\'s failures throttle a different account', function () {
    User::factory()->create(['email' => 'noisy@example.com', 'password' => 'CorrectHorse1!']);
    User::factory()->create(['email' => 'quiet@example.com', 'password' => 'CorrectHorse1!']);

    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.'.$i])
            ->postJson('/api/v1/auth/login', [
                'email' => 'noisy@example.com',
                'password' => 'WrongPassword1!',
            ]);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.200'])
        ->postJson('/api/v1/auth/login', [
            'email' => 'quiet@example.com',
            'password' => 'CorrectHorse1!',
        ])->assertSuccessful();
});

it('clears the per-account failure counter on a successful login', function () {
    User::factory()->create(['email' => 'recover@example.com', 'password' => 'CorrectHorse1!']);

    foreach (range(1, 8) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.2.'.$i])
            ->postJson('/api/v1/auth/login', [
                'email' => 'recover@example.com',
                'password' => 'WrongPassword1!',
            ]);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.2.100'])
        ->postJson('/api/v1/auth/login', [
            'email' => 'recover@example.com',
            'password' => 'CorrectHorse1!',
        ])->assertSuccessful();

    foreach (range(1, 8) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.3.'.$i])
            ->postJson('/api/v1/auth/login', [
                'email' => 'recover@example.com',
                'password' => 'WrongPassword1!',
            ])->assertUnprocessable();
    }
});

it('throttles registration separately from login', function () {
    foreach (range(1, 6) as $ignored) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'someone@example.com',
            'password' => 'WrongPassword1!',
        ]);
    }

    $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Grace',
        'last_name' => 'Hopper',
        'email' => 'grace@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertCreated();
});

it('caps registrations per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/register', [
            'first_name' => 'User',
            'last_name' => (string) $i,
            'email' => "user{$i}@example.com",
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertCreated();
    }

    $this->postJson('/api/v1/auth/register', [
        'first_name' => 'One',
        'last_name' => 'Too Many',
        'email' => 'toomany@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertStatus(429);
});
