<?php

declare(strict_types=1);

use App\Models\Country;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use GeoIp2\Database\Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function stubAuthGeoIpReader(?string $iso): void
{
    if ($iso === null) {
        app()->instance(Reader::class, new class
        {
            public function country(string $ip): mixed
            {
                throw new RuntimeException('no reader');
            }
        });

        return;
    }

    app()->instance(Reader::class, new class($iso)
    {
        public function __construct(private string $iso) {}

        public function country(string $ip): object
        {
            $iso = $this->iso;

            return new class($iso)
            {
                public object $country;

                public function __construct(string $iso)
                {
                    $this->country = new class($iso)
                    {
                        public ?string $isoCode;

                        public function __construct(string $iso)
                        {
                            $this->isoCode = $iso;
                        }
                    };
                }
            };
        }
    });
}

it('registers a new user and returns a token named after the device', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.com',
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
        'device_name' => 'iPhone 15 — Safari',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['data', 'token', 'token_type']);

    $user = User::where('email', 'ada@example.com')->firstOrFail();

    expect($user->tokens()->count())->toBe(1);
    expect($user->tokens()->first()->name)->toBe('iPhone 15 — Safari');
});

it('falls back to the User-Agent header when no device_name is provided', function () {
    $response = $this->withHeader('User-Agent', 'Mozilla/5.0 (Test Suite)')
        ->postJson('/api/v1/auth/register', [
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'email' => 'grace@example.com',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ]);

    $response->assertCreated();

    $user = User::where('email', 'grace@example.com')->firstOrFail();
    expect($user->tokens()->first()->name)->toBe('Mozilla/5.0 (Test Suite)');
});

it('login does NOT revoke existing tokens (multi-session)', function () {
    $user = User::factory()->create(['password' => 'secret-pass']);
    $existing = $user->createToken('Old iPhone')->plainTextToken;

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret-pass',
        'device_name' => 'New Pixel',
    ]);

    $response->assertOk();
    expect($user->tokens()->count())->toBe(2);

    $this->withHeader('Authorization', 'Bearer '.$existing)
        ->getJson('/api/v1/auth/me')
        ->assertOk();
});

it('login from the same device_name replaces the previous token for that device', function () {
    $user = User::factory()->create(['password' => 'secret-pass']);
    $oldToken = $user->createToken('Pixel 8 — Chrome')->plainTextToken;

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret-pass',
        'device_name' => 'Pixel 8 — Chrome',
    ])->assertOk();

    expect($user->tokens()->count())->toBe(1);

    $this->withHeader('Authorization', 'Bearer '.$oldToken)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();
});

it('rejects login with bad credentials', function () {
    User::factory()->create(['email' => 'x@example.com', 'password' => 'secret-pass']);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'x@example.com',
        'password' => 'wrong',
    ])->assertUnprocessable();
});

it('logout revokes only the current token', function () {
    $user = User::factory()->create(['password' => 'secret-pass']);
    $other = $user->createToken('Other Device')->plainTextToken;
    $current = $user->createToken('Current Device')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$current)
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent();

    expect($user->tokens()->count())->toBe(1);
    expect($user->tokens()->first()->name)->toBe('Other Device');
});

// ── Country inference at registration (Phase 5.5 Commit C) ────────────────

it('registers with default CM country and no confirmation flag when no signals are present', function () {
    stubAuthGeoIpReader(null);

    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Idris',
        'last_name' => 'Default',
        'email' => 'idris@example.com',
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ]);

    $response->assertCreated()
        ->assertJsonPath('requires_country_confirmation', false);

    $user = User::where('email', 'idris@example.com')->firstOrFail();
    $user->load('profile.country');
    expect($user->profile->country->iso_code)->toBe('CM');
});

it('registers with phone-inferred country and no confirmation flag', function () {
    stubAuthGeoIpReader('GA');

    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Aboubakar',
        'last_name' => 'Phone',
        'email' => 'aboubakar@example.com',
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
        'phone' => '66222222',
        'phone_code' => '+235',
    ]);

    $response->assertCreated()
        ->assertJsonPath('requires_country_confirmation', false);

    $user = User::where('email', 'aboubakar@example.com')->firstOrFail();
    $user->load('profile.country');
    expect($user->profile->country->iso_code)->toBe('TD');
});

it('registers with IP-inferred country and sets the confirmation flag', function () {
    stubAuthGeoIpReader('GA');

    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Lina',
        'last_name' => 'GeoIP',
        'email' => 'lina@example.com',
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ]);

    $response->assertCreated()
        ->assertJsonPath('requires_country_confirmation', true);

    $user = User::where('email', 'lina@example.com')->firstOrFail();
    $user->load('profile.country');
    expect($user->profile->country->iso_code)->toBe('GA');
});

it('honors an explicit country_iso_code override regardless of phone or IP', function () {
    stubAuthGeoIpReader('GA');

    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Omar',
        'last_name' => 'Explicit',
        'email' => 'omar@example.com',
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
        'phone' => '+237699999999',
        'country_iso_code' => 'CF',
    ]);

    $response->assertCreated()
        ->assertJsonPath('requires_country_confirmation', false);

    $user = User::where('email', 'omar@example.com')->firstOrFail();
    $user->load('profile.country');
    expect($user->profile->country->iso_code)->toBe('CF');
});
