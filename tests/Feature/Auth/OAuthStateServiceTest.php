<?php

declare(strict_types=1);

use App\Exceptions\Auth\InvalidOAuthStateException;
use App\Services\Auth\OAuthStateService;

beforeEach(function () {
    $this->service = new OAuthStateService;
});

it('issues a state and a matching PKCE pair', function () {
    $issued = $this->service->issue();

    expect($issued)->toHaveKeys(['state', 'code_verifier', 'code_challenge'])
        ->and($issued['state'])->toContain('.')
        ->and(strlen($issued['code_verifier']))->toBeGreaterThanOrEqual(43);

    $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $issued['code_verifier'], true)), '+/', '-_'), '=');
    expect($issued['code_challenge'])->toBe($expectedChallenge);
});

it('round-trips the code_verifier through consume()', function () {
    $issued = $this->service->issue();

    expect($this->service->consume($issued['state']))->toBe($issued['code_verifier']);
});

it('rejects a tampered signature', function () {
    $issued = $this->service->issue();
    [$body, $signature] = explode('.', $issued['state'], 2);
    $tampered = $body.'.'.strrev($signature);

    expect(fn () => $this->service->consume($tampered))
        ->toThrow(InvalidOAuthStateException::class, 'signature mismatch');
});

it('rejects a tampered body', function () {
    $issued = $this->service->issue();
    [$body, $signature] = explode('.', $issued['state'], 2);
    $tamperedBody = rtrim(strtr(base64_encode('{"v":1,"n":"deadbeef","e":99999999999,"cv":"x"}'), '+/', '-_'), '=');

    expect(fn () => $this->service->consume($tamperedBody.'.'.$signature))
        ->toThrow(InvalidOAuthStateException::class, 'signature mismatch');
});

it('rejects a malformed state', function () {
    expect(fn () => $this->service->consume('not-a-state'))
        ->toThrow(InvalidOAuthStateException::class, 'Malformed');
});

it('rejects an expired state', function () {
    config(['auth.oauth_state_ttl' => -1]);
    $issued = $this->service->issue();

    expect(fn () => $this->service->consume($issued['state']))
        ->toThrow(InvalidOAuthStateException::class, 'expired');
});

it('rejects replayed states (one-shot)', function () {
    $issued = $this->service->issue();

    $this->service->consume($issued['state']);

    expect(fn () => $this->service->consume($issued['state']))
        ->toThrow(InvalidOAuthStateException::class, 'already used');
});
