<?php

declare(strict_types=1);

// ── Audit finding SEC-15 (#27) — CORS over-permission ─────────────
//
// `allowed_methods` and `allowed_headers` were both ['*'] while
// `supports_credentials` was true. The origin list was already an explicit
// allow-list with no patterns, so the genuinely dangerous
// credentials-plus-reflected-any-origin combination never occurred — but a
// credentialed CORS surface should not advertise verbs and headers the API
// does not serve.
//
// No RefreshDatabase here on purpose: HandleCors answers the preflight before
// the request reaches routing, so none of these touch the database.

$allowedOrigin = 'https://app.drymhome.test';

/*
 * Pin the allow-list instead of inheriting it from the developer's .env, which
 * now feeds config/cors.php through CORS_ALLOWED_ORIGINS / FRONTEND_URL. Two
 * entries also keep php-cors on its origin-matching path: given exactly one
 * allowed origin it echoes that origin unconditionally and leaves enforcement
 * to the browser, so a single-origin list cannot demonstrate a refusal.
 */
beforeEach(function () use ($allowedOrigin) {
    config(['cors.allowed_origins' => [$allowedOrigin, 'https://admin.drymhome.test']]);
});

/**
 * Issue a browser preflight. The Access-Control-Request-* headers are what a
 * real browser sends ahead of a credentialed cross-origin request.
 */
$preflight = function (string $origin, string $method = 'POST') {
    return test()->call('OPTIONS', '/api/v1/listings', [], [], [], [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => $method,
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
    ]);
};

// Note on what is worth asserting here: php-cors never emits a literal '*'.
// Given allowed_methods = ['*'] it echoes back the method the browser asked
// for, and given allowed_headers = ['*'] it echoes the requested header list.
// So "the response does not contain a star" is green even while the wildcard
// is in place. The property that actually distinguishes a bounded config is
// that an unsupported verb or header is refused rather than reflected.

it('refuses a verb the api does not serve instead of reflecting it', function () use ($preflight, $allowedOrigin) {
    $methods = $preflight($allowedOrigin, 'TRACE')->headers->get('Access-Control-Allow-Methods');

    expect(mb_strtoupper((string) $methods))->not->toContain('TRACE');
});

it('refuses an arbitrary request header instead of reflecting it', function () use ($allowedOrigin) {
    $response = $this->call('OPTIONS', '/api/v1/listings', [], [], [], [
        'HTTP_ORIGIN' => $allowedOrigin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,x-smuggled-header',
    ]);

    $headers = mb_strtolower((string) $response->headers->get('Access-Control-Allow-Headers'));

    expect($headers)->not->toContain('x-smuggled-header')
        ->and($headers)->toContain('authorization');
});

it('advertises exactly the verbs the api serves', function () use ($preflight, $allowedOrigin) {
    $methods = $preflight($allowedOrigin)->headers->get('Access-Control-Allow-Methods');

    // Every verb in routes/api.php, and nothing beyond it.
    expect($methods)->toContain('GET', 'POST', 'PUT', 'PATCH', 'DELETE')
        ->and($methods)->not->toContain('TRACE')
        ->and($methods)->not->toContain('CONNECT');
});

it('advertises the headers the spa actually sends', function () use ($preflight, $allowedOrigin) {
    $headers = $preflight($allowedOrigin)->headers->get('Access-Control-Allow-Headers');

    // Authorization carries the Sanctum bearer token; application/json is not a
    // CORS-safelisted Content-Type, so both must be advertised explicitly or
    // every authenticated cross-origin request fails preflight.
    expect(mb_strtolower((string) $headers))
        ->toContain('authorization')
        ->toContain('content-type');
});

// ── Preservation guards — behaviour that must survive the tightening ──

it('still allows the configured frontend origin', function () use ($preflight, $allowedOrigin) {
    $response = $preflight($allowedOrigin);

    expect($response->headers->get('Access-Control-Allow-Origin'))->toBe($allowedOrigin)
        ->and($response->headers->get('Access-Control-Allow-Credentials'))->toBe('true');
});

it('still refuses an origin that is not on the allow list', function () use ($preflight) {
    $response = $preflight('https://evil.example');

    expect($response->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});
