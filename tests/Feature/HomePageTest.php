<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

it('lists only operations that exist in the API', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn ($route): array => array_map(fn (string $method): string => "{$method} /{$route->uri()}", $route->methods()));

    $listed = collect(trans('home.rooms', [], 'fr'))
        ->flatMap(fn (array $room): array => $room['operations'])
        ->map(fn (array $operation): string => "{$operation['method']} /api/v1{$operation['path']}");

    expect($listed)->toHaveCount(18)
        ->and($listed->diff($routes)->values()->all())->toBe([]);

    $page = $this->get('/')->assertOk();

    $listed->each(fn (string $operation) => $page->assertSee(explode(' ', $operation)[1]));
});

it('sends visitors to the configured client app', function (): void {
    config(['app.frontend_url' => 'https://client.example']);

    $this->get('/')->assertOk()->assertSee('href="https://client.example"', false);
});

it('links to the Swagger documentation only for visitors who may open it', function (bool $allowed): void {
    Gate::define('viewApiDocs', fn ($user = null): bool => $allowed);

    $page = $this->get('/')->assertOk();

    $allowed
        ? $page->assertSee(route('scramble.docs.ui'))->assertSee('Ouvrir la documentation Swagger')
        : $page->assertDontSee(route('scramble.docs.ui'))->assertDontSee('Ouvrir la documentation Swagger');
})->with(['allowed' => true, 'refused' => false]);
