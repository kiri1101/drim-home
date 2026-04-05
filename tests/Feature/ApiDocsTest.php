<?php

declare(strict_types=1);

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

// ── Scramble API Docs Access ────────────────────────────────────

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

// ── Production Safety Command ────���──────────────────────────────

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
