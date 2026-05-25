<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Models\User;
use App\Services\Auth\OAuthStateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery\MockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function mockSocialiteRedirect(string $provider, string $targetUrl = 'https://accounts.google.com/o/oauth2/auth?client_id=x'): void
{
    $driver = Mockery::mock();
    $driver->shouldReceive('stateless')->andReturnSelf();
    $driver->shouldReceive('with')->andReturnSelf();
    $driver->shouldReceive('redirect')->andReturn(new RedirectResponse($targetUrl));

    Socialite::shouldReceive('driver')->with($provider)->andReturn($driver);
}

function mockSocialiteUser(string $provider, array $userData): void
{
    /** @var SocialiteUser&MockInterface $socialUser */
    $socialUser = Mockery::mock(SocialiteUser::class);
    $socialUser->shouldReceive('getId')->andReturn($userData['id']);
    $socialUser->shouldReceive('getEmail')->andReturn($userData['email'] ?? null);
    $socialUser->shouldReceive('getName')->andReturn($userData['name'] ?? null);

    $driver = Mockery::mock();
    $driver->shouldReceive('stateless')->andReturnSelf();
    $driver->shouldReceive('with')->andReturnSelf();
    $driver->shouldReceive('user')->andReturn($socialUser);

    Socialite::shouldReceive('driver')->with($provider)->andReturn($driver);
}

it('returns a JSON redirect URL with a signed state', function () {
    mockSocialiteRedirect('google');

    $response = $this->getJson('/api/v1/auth/social/google/redirect');

    $response->assertOk()
        ->assertJsonStructure(['url', 'state']);

    $state = $response->json('state');
    expect($state)->toContain('.');

    // The issued state must verify cleanly via the service.
    $verifier = app(OAuthStateService::class)->consume($state);
    expect(strlen($verifier))->toBeGreaterThanOrEqual(43);
});

it('rejects unknown providers in the redirect route', function () {
    $this->getJson('/api/v1/auth/social/twitter/redirect')->assertNotFound();
});

it('callback creates a new user and returns a Sanctum token', function () {
    mockSocialiteUser('google', [
        'id' => 'google-123',
        'email' => 'newuser@example.com',
        'name' => 'New User',
    ]);

    $state = app(OAuthStateService::class)->issue()['state'];

    $response = $this->postJson('/api/v1/auth/social/google/callback', [
        'code' => 'fake-code',
        'state' => $state,
        'device_name' => 'Test Device',
    ]);

    $response->assertCreated()
        ->assertJsonPath('is_new', true)
        ->assertJsonStructure(['data', 'token', 'token_type']);

    $user = User::where('email', 'newuser@example.com')->firstOrFail();
    expect($user->social_provider)->toBe(SocialProvider::Google);
    expect($user->social_provider_id)->toBe('google-123');
    expect($user->tokens()->first()->name)->toBe('Test Device');
});

it('callback returns an existing linked user without creating a new one', function () {
    $user = User::factory()->create([
        'email' => 'existing@example.com',
        'social_provider' => SocialProvider::Google,
        'social_provider_id' => 'google-existing',
    ]);

    mockSocialiteUser('google', [
        'id' => 'google-existing',
        'email' => 'existing@example.com',
        'name' => 'Existing User',
    ]);

    $state = app(OAuthStateService::class)->issue()['state'];

    $response = $this->postJson('/api/v1/auth/social/google/callback', [
        'code' => 'fake-code',
        'state' => $state,
    ]);

    $response->assertOk()
        ->assertJsonPath('is_new', false);

    expect(User::count())->toBe(1);
});

it('callback rejects an email collision with Policy B', function () {
    User::factory()->create([
        'email' => 'collide@example.com',
        'social_provider' => null,
        'social_provider_id' => null,
    ]);

    mockSocialiteUser('google', [
        'id' => 'google-attacker',
        'email' => 'collide@example.com',
        'name' => 'Attacker',
    ]);

    $state = app(OAuthStateService::class)->issue()['state'];

    $response = $this->postJson('/api/v1/auth/social/google/callback', [
        'code' => 'fake-code',
        'state' => $state,
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'EMAIL_EXISTS_REQUIRES_LINK')
        ->assertJsonPath('email', 'collide@example.com')
        ->assertJsonPath('provider', 'google');

    // The local account must not be silently linked.
    $unchanged = User::where('email', 'collide@example.com')->firstOrFail();
    expect($unchanged->social_provider)->toBeNull();
    expect($unchanged->social_provider_id)->toBeNull();
});

it('callback rejects an invalid state', function () {
    $response = $this->postJson('/api/v1/auth/social/google/callback', [
        'code' => 'fake-code',
        'state' => 'totally-bogus',
    ]);

    $response->assertForbidden()
        ->assertJsonPath('code', 'INVALID_OAUTH_STATE');
});

it('callback rejects a replayed state', function () {
    mockSocialiteUser('google', [
        'id' => 'google-replay',
        'email' => 'replay@example.com',
        'name' => 'Replay User',
    ]);

    $state = app(OAuthStateService::class)->issue()['state'];

    $this->postJson('/api/v1/auth/social/google/callback', [
        'code' => 'fake-code',
        'state' => $state,
    ])->assertCreated();

    $second = $this->postJson('/api/v1/auth/social/google/callback', [
        'code' => 'fake-code',
        'state' => $state,
    ]);

    $second->assertForbidden()
        ->assertJsonPath('code', 'INVALID_OAUTH_STATE');
});

it('callback validates the request body shape', function () {
    $this->postJson('/api/v1/auth/social/google/callback', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code', 'state']);
});
