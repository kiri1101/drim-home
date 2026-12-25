<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config([
        'trustedproxy.proxies' => '127.0.0.1',
        'throttle.account_per_ip_per_minute' => 14,
        'throttle.emailed_link_per_minute' => 3,
        'throttle.social_per_minute' => 3,
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
        'services.google.redirect' => 'http://localhost/callback',
    ]);
});

function openLink(string $url, string $address = '198.51.100.9'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $address])->get($url);
}

function askGoogleAs(string $deviceId): TestResponse
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeader('X-Device-Id', $deviceId)
        ->getJson('/api/v1/auth/social/google/redirect');
}

dataset('emailed links', ['email/verify', 'email/change/confirm', 'email/change/cancel']);

it('lets twelve people behind one address confirm their email in the same minute', function (): void {
    $people = User::factory()->count(12)->unverified()->create();

    foreach ($people as $person) {
        openLink(URL::temporarySignedRoute('api.v1.auth.email.verify', now()->addHour(), ['id' => $person->id, 'hash' => sha1($person->email)]))
            ->assertRedirectContains('status=success');
    }

    expect(User::whereNotNull('email_verified_at')->count())->toBe(12);
});

it('stops one link that is opened again and again, and nobody else', function (string $path): void {
    foreach (range(1, 3) as $attempt) {
        openLink("/api/v1/auth/{$path}/1/wrong")->assertRedirect();
    }

    openLink("/api/v1/auth/{$path}/1/wrong")->assertTooManyRequests();
    openLink("/api/v1/auth/{$path}/1/another-guess")->assertTooManyRequests();
    openLink("/api/v1/auth/{$path}/2/wrong")->assertRedirect();
    openLink("/api/v1/auth/{$path}/1/wrong", '198.51.100.10')->assertRedirect();
})->with('emailed links');

it('caps guesses over many accounts at the per-IP ceiling', function (string $path): void {
    foreach (range(1, 14) as $id) {
        openLink("/api/v1/auth/{$path}/{$id}/wrong")->assertRedirect();
    }

    openLink("/api/v1/auth/{$path}/15/wrong")->assertTooManyRequests();
})->with('emailed links');

it('counts social sign-in per device, under the per-IP ceiling', function (): void {
    $busy = (string) Str::uuid();

    foreach (range(1, 3) as $attempt) {
        askGoogleAs($busy)->assertOk();
    }

    askGoogleAs($busy)->assertTooManyRequests();

    foreach (range(1, 11) as $attempt) {
        askGoogleAs((string) Str::uuid())->assertOk();
    }

    askGoogleAs((string) Str::uuid())->assertTooManyRequests();
});

it('limits the social callback per device too', function (): void {
    $callback = fn (string $device): TestResponse => test()
        ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeader('X-Device-Id', $device)
        ->postJson('/api/v1/auth/social/google/callback', []);
    $busy = (string) Str::uuid();

    foreach (range(1, 3) as $attempt) {
        $callback($busy)->assertUnprocessable();
    }

    $callback($busy)->assertTooManyRequests();
    $callback((string) Str::uuid())->assertUnprocessable();
});
