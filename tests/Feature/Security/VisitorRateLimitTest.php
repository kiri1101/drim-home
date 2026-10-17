<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/*
 * Guests are limited per device, behind a per-IP ceiling (Phase C1, spec §1).
 * A LAN or a carrier-grade NAT puts many people behind one address, and one
 * busy device must not lock the rest out. The device id is sent by the Nuxt
 * server as X-Device-Id and believed only from a trusted proxy.
 *
 * Budgets are shrunk per test so a limit is reached in a handful of requests.
 */

beforeEach(function (): void {
    config([
        'trustedproxy.proxies' => '127.0.0.1',
        'throttle.public_per_minute' => 3,
        'throttle.api_per_minute' => 2,
        'throttle.per_ip_per_minute' => 5,
    ]);
});

/** One public read, sent the way the Nuxt server sends it. */
function publicReadAs(string $deviceId, string $remoteAddr = '127.0.0.1'): TestResponse
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
        ->withHeader('X-Device-Id', $deviceId)
        ->getJson('/api/v1/property-types');
}

it('gives two devices behind one address separate budgets', function (): void {
    $busy = (string) Str::uuid();

    foreach (range(1, 3) as $attempt) {
        publicReadAs($busy)->assertOk();
    }

    publicReadAs($busy)->assertTooManyRequests();
    publicReadAs((string) Str::uuid())->assertOk();
});

it('still stops a client that changes its device id on every request', function (): void {
    foreach (range(1, 5) as $attempt) {
        publicReadAs((string) Str::uuid())->assertOk();
    }

    publicReadAs((string) Str::uuid())->assertTooManyRequests();
});

it('ignores X-Device-Id from an address that is not a trusted proxy', function (): void {
    foreach (range(1, 3) as $attempt) {
        publicReadAs((string) Str::uuid(), '198.51.100.9')->assertOk();
    }

    publicReadAs((string) Str::uuid(), '198.51.100.9')->assertTooManyRequests();
});

it('treats a malformed device id as no device id', function (): void {
    foreach (['not-a-uuid-1', 'not-a-uuid-2', ' '.Str::uuid()] as $garbage) {
        publicReadAs($garbage)->assertOk();
    }

    publicReadAs('not-a-uuid-4')->assertTooManyRequests();
});

it('counts one device whatever the case of its id', function (): void {
    $device = (string) Str::uuid();

    publicReadAs($device)->assertOk();
    publicReadAs(Str::upper($device))->assertOk();
    publicReadAs($device)->assertOk();

    publicReadAs(Str::upper($device))->assertTooManyRequests();
});

it('limits a signed-in user per account, not per address', function (): void {
    [$first, $second] = User::factory()->count(2)->create()->all();

    foreach (range(1, 2) as $attempt) {
        $this->actingAs($first, 'sanctum')->getJson('/api/v1/auth/me')->assertOk();
    }

    $this->actingAs($first, 'sanctum')->getJson('/api/v1/auth/me')->assertTooManyRequests();
    $this->actingAs($second, 'sanctum')->getJson('/api/v1/auth/me')->assertOk();
});

it('throttles every public read with the public limiter', function (string $path): void {
    $this->getJson(str_replace('{uuid}', (string) Str::uuid(), $path))
        ->assertHeader('X-RateLimit-Limit', '3');
})->with([
    '/api/v1/property-types',
    '/api/v1/amenities',
    '/api/v1/locations/tree',
    '/api/v1/locations',
    '/api/v1/locations/{uuid}',
    '/api/v1/plans',
    '/api/v1/listings/map',
    '/api/v1/listings',
    '/api/v1/listings/{uuid}',
    '/api/v1/agents/{uuid}',
    '/api/v1/agents/{uuid}/listings',
    '/api/v1/agents/{uuid}/reviews',
    '/api/v1/trust-scores/{uuid}',
]);
