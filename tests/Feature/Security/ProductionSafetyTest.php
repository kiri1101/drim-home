<?php

declare(strict_types=1);

it('fails when the reverb secret is still the committed placeholder', function () {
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

it('fails when jobs run inside the request instead of a worker', function (string $connection, string $expected) {
    config(['queue.default' => $connection]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain($expected)
        ->assertFailed();
})->with([
    'sync' => ['sync', '[FAIL] QUEUE_CONNECTION'],
    'deferred' => ['deferred', '[FAIL] QUEUE_CONNECTION'],
    'unknown' => ['databse', '[FAIL] QUEUE_CONNECTION'],
    'database' => ['database', '[PASS] Jobs go to a queue worker'],
]);

it('fails when a queue hands out jobs before the change is saved', function (string $connection): void {
    config(['queue.default' => $connection, "queue.connections.{$connection}.after_commit" => false]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] QUEUE_CONNECTION')
        ->assertFailed();
})->with(['database', 'redis', 'sqs', 'beanstalkd']);

it('accepts every worker queue as it is configured', function (string $connection): void {
    config(['queue.default' => $connection]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[PASS] Jobs go to a queue worker')
        ->assertFailed();
})->with(['redis', 'sqs', 'beanstalkd']);

it('checks that people agree to final texts', function (bool $required, array $changes, string $expected) {
    config([
        'agreements.required' => $required,
        'agreements.versions' => ['terms' => '2027-01-15', 'privacy' => '2027-01-15', 'identity' => '2027-01-15', 'adult' => '18', ...$changes],
    ]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain($expected)
        ->assertFailed();
})->with([
    'final texts' => [true, [], '[PASS] People agree to final texts'],
    'longest version' => [true, ['terms' => str_repeat('v', 40)], '[PASS] People agree to final texts'],
    'rule switched off' => [false, [], '[FAIL] AGREEMENTS_REQUIRED'],
    'provisional terms' => [true, ['terms' => 'provisoire-1'], '[FAIL] The text "terms"'],
    'provisional privacy policy' => [true, ['privacy' => 'provisoire-1'], '[FAIL] The text "privacy"'],
    'provisional identity text' => [true, ['identity' => 'provisoire-1'], '[FAIL] The text "identity"'],
    'provisional with a capital' => [true, ['terms' => 'Provisoire-1'], '[FAIL] The text "terms"'],
    'no version' => [true, ['terms' => ''], '[FAIL] The text "terms"'],
    'only a space' => [true, ['terms' => ' '], '[FAIL] The text "terms"'],
    'space at the end' => [true, ['terms' => '2027-01-15 '], '[FAIL] The text "terms"'],
    'too long to record' => [true, ['terms' => str_repeat('v', 41)], '[FAIL] The text "terms"'],
]);

it('checks that expired data is erased', function (bool $enabled, int $chatDays, string $expected) {
    config(['retention.enabled' => $enabled, 'retention.days.chat' => $chatDays]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain($expected)
        ->assertFailed();
})->with([
    'on' => [true, 1, '[PASS] Data is erased'],
    'switched off' => [false, 1, '[FAIL] Expired data is not erased'],
    'period of zero' => [true, 0, 'at least one day: chat'],
]);
