<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Laravel believes X-Forwarded-For only from the addresses in TRUSTED_PROXIES
 * (Phase C1, spec §1). The backend stays publicly reachable for webhooks,
 * social callbacks and the admin app; trusting every caller would let anyone
 * choose the IP that the rate limits and the guest country fence key on.
 */

beforeEach(function (): void {
    Route::get('/__probe/ip', fn (Request $request): array => ['ip' => $request->ip()]);
});

it('reads the trusted proxies from TRUSTED_PROXIES', function (): void {
    $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = '10.0.0.1,10.0.0.2';

    try {
        $this->refreshApplication();

        expect(config('trustedproxy.proxies'))->toBe('10.0.0.1,10.0.0.2');
    } finally {
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
        $this->refreshApplication();
    }
});

it('trusts nobody when TRUSTED_PROXIES is empty', function (): void {
    $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = '';

    try {
        $this->refreshApplication();

        expect(config('trustedproxy.proxies'))->toBeNull();
    } finally {
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
        $this->refreshApplication();
    }
});

it('honours X-Forwarded-For from a trusted proxy', function (): void {
    config(['trustedproxy.proxies' => '10.0.0.1']);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeader('X-Forwarded-For', '203.0.113.7')
        ->getJson('/__probe/ip')
        ->assertExactJson(['ip' => '203.0.113.7']);
});

it('ignores X-Forwarded-For from any other address', function (): void {
    config(['trustedproxy.proxies' => '10.0.0.1']);

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
        ->withHeader('X-Forwarded-For', '203.0.113.7')
        ->getJson('/__probe/ip')
        ->assertExactJson(['ip' => '198.51.100.9']);
});
