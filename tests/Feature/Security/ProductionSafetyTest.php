<?php

declare(strict_types=1);

// ── Audit findings SEC-16 (#28) and SEC-15 (#27) — deploy guard ───
//
// `app:verify-production-safety` already asserted that Scramble is absent and
// APP_DEBUG is off. Two blind-copy hazards it did not cover:
//
//   * `.env.example` ships placeholder Reverb credentials. Deployed verbatim
//     they are a publicly-known broadcast secret.
//   * `config/cors.php` hardcoded localhost origins, so a credentialed CORS
//     allow-list containing developer machines could reach production.
//
// The command exits non-zero in this suite regardless, because Scramble is a
// dev dependency and therefore installed — matching the existing assertions in
// tests/Feature/ApiDocsTest.php. Each test below pins its own check's line.

it('fails when the reverb secret is still the committed placeholder', function () {
    // The literal value in .env.example — never valid outside local.
    config(['broadcasting.connections.reverb.secret' => 'drim-home-secret']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] REVERB_APP_SECRET')
        ->assertFailed();
});

it('fails when the reverb secret is empty', function () {
    config(['broadcasting.connections.reverb.secret' => '']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] REVERB_APP_SECRET')
        ->assertFailed();
});

it('passes the reverb check with a generated secret', function () {
    config(['broadcasting.connections.reverb.secret' => 'S6mLq2FhbG9uZ3JhbmRvbXNlY3JldA']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[PASS] REVERB_APP_SECRET')
        ->assertFailed();
});

it('fails when a developer origin is on the cors allow list', function () {
    config(['cors.allowed_origins' => ['https://app.drymhome.com', 'http://localhost:3000']]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] CORS')
        ->assertFailed();
});

it('fails on a loopback ip origin, not just the localhost hostname', function () {
    config(['cors.allowed_origins' => ['http://127.0.0.1:3000']]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] CORS')
        ->assertFailed();
});

it('passes the cors check when only real origins are allowed', function () {
    config(['cors.allowed_origins' => ['https://app.drymhome.com']]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[PASS] CORS')
        ->assertFailed();
});

it('fails when the cors allow list is wildcarded', function () {
    config(['cors.allowed_origins' => ['*']]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] CORS')
        ->assertFailed();
});

// ── FRONTEND_URL must be exactly one absolute URL ────────────────
//
// Six call sites read it. `config/cors.php` splits it on commas; the other five
// concatenate it as a string to build redirect targets, OAuth callback URIs and
// the payment open-redirect allow-host. A comma-separated value therefore passes
// the one check a human would exercise in a browser while silently producing
// malformed URLs everywhere else -- including a password-reset link that goes out
// by email, and an open-redirect guard whose parsed host can never match anything.
//
// Multiple frontend origins belong in CORS_ALLOWED_ORIGINS, which is built for a
// list. This guard makes the mistake a failed deploy rather than a silent one.

it('fails when frontend_url holds more than one url', function () {
    config(['app.frontend_url' => 'https://app.drymhome.com, https://admin.drymhome.com']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] FRONTEND_URL')
        ->assertFailed();
});

it('fails when frontend_url is empty', function () {
    config(['app.frontend_url' => '']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] FRONTEND_URL')
        ->assertFailed();
});

it('fails when frontend_url has no scheme', function () {
    config(['app.frontend_url' => 'app.drymhome.com']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] FRONTEND_URL')
        ->assertFailed();
});

it('fails when frontend_url carries a path, since every caller appends its own', function () {
    config(['app.frontend_url' => 'https://app.drymhome.com/app']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] FRONTEND_URL')
        ->assertFailed();
});

it('passes the frontend_url check on a single absolute origin', function () {
    config(['app.frontend_url' => 'https://app.drymhome.com']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[PASS] FRONTEND_URL')
        ->assertFailed();
});

it('tolerates a trailing slash, which every caller already rtrims', function () {
    config(['app.frontend_url' => 'https://app.drymhome.com/']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[PASS] FRONTEND_URL')
        ->assertFailed();
});
