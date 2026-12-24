<?php

declare(strict_types=1);

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('serves the docs ui page on local environment', function () {
    $this->get('/docs/api')->assertOk();
});

it('serves the openapi json spec on local environment', function () {
    $this->getJson('/docs/api.json')
        ->assertOk()
        ->assertJsonFragment(['title' => 'Drim Home API']);
});

it('includes sanctum bearer security scheme in openapi spec', function () {
    $response = $this->getJson('/docs/api.json')->assertOk();

    $spec = $response->json();

    expect($spec['components']['securitySchemes'] ?? [])->toHaveKey('http');
});

it('fails production safety check when scramble is installed', function () {
    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] dedoc/scramble is installed')
        ->assertFailed();
});

it('reports app debug status', function () {
    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('APP_DEBUG')
        ->assertFailed();
});

it('registers the docs routes everywhere except in production', function (string $environment, bool $registered) {
    $result = Process::path(base_path())
        ->env(['APP_ENV' => $environment, 'VERIFICATION_HASH_PEPPER' => 'pepper', 'MAXMIND_LICENSE_KEY' => 'key'])
        ->run([PHP_BINARY, 'artisan', 'route:list', '--json']);

    $uris = collect(json_decode($result->throw()->output(), true))->pluck('uri');

    expect($uris)->toContain('api/v1/listings')
        ->and($uris->contains('docs/api'))->toBe($registered)
        ->and($uris->contains('docs/api.json'))->toBe($registered);
})->with([
    'local' => ['local', true],
    'production' => ['production', false],
]);
