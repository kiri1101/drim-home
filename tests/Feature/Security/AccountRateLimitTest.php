<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/*
 * #224: sign-up, sign-in and password reset are limited per device, under a
 * per-IP ceiling, as C1 made the api and public limiters. On mobile data in
 * Douala thousands of phones can share one address, so strangers on one IP
 * must not use up each other's budget. The per-email budgets stay: they
 * protect one account and one inbox whatever the device.
 *
 * The ceiling is shrunk to 8 so it is reached in a handful of requests.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    config([
        'trustedproxy.proxies' => '127.0.0.1',
        'throttle.account_per_ip_per_minute' => 8,
    ]);
});

/** One account request, sent the way the Nuxt server sends it: from the trusted proxy, vouching for a device. */
function accountRequestAs(string $deviceId, string $path, array $body): TestResponse
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeader('X-Device-Id', $deviceId)
        ->postJson("/api/v1/auth/{$path}", $body);
}

function signUpAs(string $deviceId): TestResponse
{
    $n = Str::lower(Str::random(10));

    return accountRequestAs($deviceId, 'register', ['first_name' => 'Aïcha', 'last_name' => 'Mbarga',
        'email' => "aicha.{$n}@mail.com", 'password' => 'Password123!', 'password_confirmation' => 'Password123!']);
}

it('gives two devices behind one address separate sign-up budgets', function (): void {
    $busy = (string) Str::uuid();

    foreach (range(1, 5) as $attempt) {
        signUpAs($busy)->assertCreated();
    }

    signUpAs($busy)->assertTooManyRequests();
    signUpAs((string) Str::uuid())->assertCreated();
});

it('still caps sign-ups across devices at the per-IP ceiling', function (): void {
    foreach (range(1, 8) as $attempt) {
        signUpAs((string) Str::uuid())->assertCreated();
    }

    signUpAs((string) Str::uuid())->assertTooManyRequests();
});

it('keeps the per-email reset budget across devices', function (): void {
    User::factory()->create(['email' => 'aicha@mail.com']);

    foreach (range(1, 3) as $attempt) {
        accountRequestAs((string) Str::uuid(), 'password/forgot', ['email' => 'aicha@mail.com'])->assertOk();
    }

    accountRequestAs((string) Str::uuid(), 'password/forgot', ['email' => 'aicha@mail.com'])->assertTooManyRequests();
});

it('limits sign-in attempts per email and device', function (): void {
    User::factory()->create(['email' => 'aicha@mail.com', 'password' => 'Password123!']);
    $device = (string) Str::uuid();
    $wrong = ['email' => 'aicha@mail.com', 'password' => 'Wrong-password-1'];

    foreach (range(1, 5) as $attempt) {
        accountRequestAs($device, 'login', $wrong)->assertUnprocessable();
    }

    accountRequestAs($device, 'login', $wrong)->assertTooManyRequests();
    accountRequestAs((string) Str::uuid(), 'login', $wrong)->assertUnprocessable();
});
