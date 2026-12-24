<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Models\User;
use App\Services\Auth\OAuthStateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['trustedproxy.proxies' => '127.0.0.1']);
    $this->seed(RoleSeeder::class);
});

function signInOn(?string $deviceId, User $user, string $name = 'Chrome · Android', string $remoteAddr = '127.0.0.1'): TestResponse
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
        ->withHeaders($deviceId === null ? [] : ['X-Device-Id' => $deviceId])
        ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => $name])
        ->assertOk();
}

function newDeviceAlerts(User $user): int
{
    return $user->notifications()->where('type', 'login_from_new_device')->count();
}

it('keeps two phones with the same name signed in, and announces both', function (): void {
    $user = User::factory()->create();

    $first = signInOn((string) Str::uuid(), $user)->json('token');
    signInOn((string) Str::uuid(), $user);

    expect($user->tokens()->count())->toBe(2)
        ->and(newDeviceAlerts($user))->toBe(2);

    $this->withToken($first)->getJson('/api/v1/auth/me')->assertOk();
});

it('replaces the session of a device that signs in again, whatever its name or the case of its id', function (): void {
    $user = User::factory()->create();
    $device = (string) Str::uuid();

    $first = signInOn($device, $user)->json('token');
    signInOn(Str::upper($device), $user, 'Chrome 131 · Android');

    expect($user->tokens()->pluck('name')->all())->toBe(['Chrome 131 · Android'])
        ->and(newDeviceAlerts($user))->toBe(1);

    $this->withToken($first)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('leaves the other account of a shared device signed in', function (): void {
    [$aicha, $boris] = User::factory()->count(2)->create()->all();
    $device = (string) Str::uuid();

    signInOn($device, $aicha);
    signInOn($device, $boris);

    expect($aicha->tokens()->count())->toBe(1)
        ->and($boris->tokens()->count())->toBe(1)
        ->and(newDeviceAlerts($boris))->toBe(1);
});

it('does not let an unidentified client sign out an identified device of the same name', function (): void {
    $user = User::factory()->create();

    signInOn((string) Str::uuid(), $user);
    test()->flushHeaders();
    signInOn(null, $user);
    signInOn(null, $user);

    expect($user->tokens()->count())->toBe(2)
        ->and(newDeviceAlerts($user))->toBe(2);
});

it('ignores a device id sent from an address that is not a trusted proxy', function (): void {
    $user = User::factory()->create();

    signInOn((string) Str::uuid(), $user, remoteAddr: '203.0.113.9');

    expect($user->tokens()->sole()->device_id)->toBeNull();
});

it('remembers the device of a sign-up, so its next sign-in raises no alert', function (string $path, array $extra): void {
    $device = (string) Str::uuid();

    $this->withHeader('X-Device-Id', $device)->postJson("/api/v1/auth/{$path}", [
        'first_name' => 'Aïcha', 'last_name' => 'Mbarga', 'email' => 'aicha@example.com',
        'password' => 'password', 'password_confirmation' => 'password', 'device_name' => 'Chrome · Android', ...$extra,
    ])->assertCreated();

    $user = User::query()->where('email', 'aicha@example.com')->sole();
    signInOn($device, $user);

    expect($user->tokens()->sole()->device_id)->toBe($device)
        ->and(newDeviceAlerts($user))->toBe(0);
})->with([
    'renter' => ['register', []],
    'agent' => ['register/agent', ['agency_name' => 'Agence Test', 'zone_proposals' => ['Bastos']]],
]);

it('keeps two phones with the same name signed in through a social provider', function (): void {
    $user = User::factory()->create(['social_provider' => SocialProvider::Google, 'social_provider_id' => 'google-1']);
    $social = Mockery::mock(SocialiteUser::class);
    $social->shouldReceive('getId')->andReturn('google-1');
    $driver = Mockery::mock();
    $driver->shouldReceive('stateless', 'with')->andReturnSelf();
    $driver->shouldReceive('user')->andReturn($social);
    Socialite::shouldReceive('driver')->andReturn($driver);
    [$phone, $tablet] = [(string) Str::uuid(), (string) Str::uuid()];

    foreach ([$phone, $tablet, $phone] as $device) {
        $this->withHeader('X-Device-Id', $device)->postJson('/api/v1/auth/social/google/callback', [
            'code' => 'code', 'state' => app(OAuthStateService::class)->issue()['state'], 'device_name' => 'Chrome · Android',
        ])->assertOk();
    }

    expect($user->tokens()->orderBy('id')->pluck('device_id')->all())->toBe([$tablet, $phone]);
});

it('never shows the device id in the list of sessions', function (): void {
    $user = User::factory()->create();
    $device = (string) Str::uuid();
    $token = signInOn($device, $user)->json('token');

    $sessions = $this->withToken($token)->getJson('/api/v1/auth/sessions')->assertOk()->assertJsonCount(1, 'data');

    expect($sessions->getContent())->not->toContain($device);
});
