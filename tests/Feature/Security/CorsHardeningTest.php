<?php

declare(strict_types=1);

$allowedOrigin = 'https://app.drymhome.test';

beforeEach(function () use ($allowedOrigin) {
    config(['cors.allowed_origins' => [$allowedOrigin, 'https://admin.drymhome.test']]);
});

$preflight = function (string $origin, string $method = 'POST') {
    return test()->call('OPTIONS', '/api/v1/listings', [], [], [], [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => $method,
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
    ]);
};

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

    expect($methods)->toContain('GET', 'POST', 'PUT', 'PATCH', 'DELETE')
        ->and($methods)->not->toContain('TRACE')
        ->and($methods)->not->toContain('CONNECT');
});

it('advertises the headers the spa actually sends', function () use ($preflight, $allowedOrigin) {
    $headers = $preflight($allowedOrigin)->headers->get('Access-Control-Allow-Headers');

    expect(mb_strtolower((string) $headers))
        ->toContain('authorization')
        ->toContain('content-type');
});

it('still allows the configured frontend origin', function () use ($preflight, $allowedOrigin) {
    $response = $preflight($allowedOrigin);

    expect($response->headers->get('Access-Control-Allow-Origin'))->toBe($allowedOrigin)
        ->and($response->headers->get('Access-Control-Allow-Credentials'))->toBe('true');
});

it('still refuses an origin that is not on the allow list', function () use ($preflight) {
    $response = $preflight('https://evil.example');

    expect($response->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});
