<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

it('lists the user\'s active sessions and flags the current one', function () {
    $user = User::factory()->create();
    $user->createToken('Old Laptop');
    $currentToken = $user->createToken('Current Phone')->plainTextToken;

    $response = $this->withHeader('Authorization', 'Bearer '.$currentToken)
        ->getJson('/api/v1/auth/sessions');

    $response->assertOk()
        ->assertJsonCount(2, 'data');

    $sessions = collect($response->json('data'));
    $current = $sessions->firstWhere('name', 'Current Phone');
    $other = $sessions->firstWhere('name', 'Old Laptop');

    expect($current['is_current'])->toBeTrue();
    expect($other['is_current'])->toBeFalse();
});

it('revokes a specific session by id', function () {
    $user = User::factory()->create();
    $kept = $user->createToken('Keep Me')->plainTextToken;
    $doomed = $user->createToken('Revoke Me');

    $this->withHeader('Authorization', 'Bearer '.$kept)
        ->deleteJson('/api/v1/auth/sessions/'.$doomed->accessToken->id)
        ->assertNoContent();

    expect($user->tokens()->count())->toBe(1);
    expect($user->tokens()->first()->name)->toBe('Keep Me');
});

it('returns 404 when revoking a session that does not belong to the user', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $aliceToken = $alice->createToken('Alice Phone')->plainTextToken;
    $bobToken = $bob->createToken('Bob Phone');

    $this->withHeader('Authorization', 'Bearer '.$aliceToken)
        ->deleteJson('/api/v1/auth/sessions/'.$bobToken->accessToken->id)
        ->assertNotFound();

    expect($bob->tokens()->count())->toBe(1);
});

it('logout-everywhere revokes every session including the current one', function () {
    $user = User::factory()->create();
    $user->createToken('Phone');
    $user->createToken('Laptop');
    $current = $user->createToken('Current')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$current)
        ->postJson('/api/v1/auth/logout-everywhere')
        ->assertNoContent();

    expect($user->tokens()->count())->toBe(0);

    // The Auth manager caches resolved guards across HTTP requests inside the
    // shared test container; reset it so the next bearer-auth call hits the DB
    // instead of returning the previously cached user.
    Auth::forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$current)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();
});

it('session endpoints require authentication', function () {
    $this->getJson('/api/v1/auth/sessions')->assertUnauthorized();
    $this->deleteJson('/api/v1/auth/sessions/1')->assertUnauthorized();
    $this->postJson('/api/v1/auth/logout-everywhere')->assertUnauthorized();
});

it('configures sanctum token expiry from SANCTUM_TOKEN_TTL_MINUTES', function () {
    expect(config('sanctum.expiration'))->toEqual(43200);
});
