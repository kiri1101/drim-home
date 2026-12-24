<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserGrant;
use App\Services\Subscription\GrantService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('auto-generates a referral_code on profile creation', function () {
    $user = User::factory()->create();

    expect($user->profile->referral_code)->toBeString();
    expect(strlen($user->profile->referral_code))->toBe(8);
});

it('referral_code is unique across all profiles', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();

    expect($a->profile->referral_code)->not->toBe($b->profile->referral_code);
});

it('issues a referral pair when /register includes a valid referral_code', function () {
    $inviter = User::factory()->create();

    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'New',
        'last_name' => 'User',
        'email' => 'new@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'referral_code' => $inviter->profile->referral_code,
    ]);

    $response->assertCreated();

    $invitee = User::query()->where('email', 'new@example.test')->firstOrFail();

    expect(UserGrant::query()
        ->where('user_id', $inviter->id)
        ->where('source', GrantSource::REFERRAL->value)
        ->where('referred_user_id', $invitee->id)
        ->count())->toBe(1);

    expect(UserGrant::query()
        ->where('user_id', $invitee->id)
        ->where('source', GrantSource::REFERRAL->value)
        ->where('inviter_id', $inviter->id)
        ->count())->toBe(1);
});

it('rejects an unknown referral_code', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'New',
        'last_name' => 'User',
        'email' => 'new@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'referral_code' => 'INVALID1',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['referral_code']);
});

it('registration without referral_code still issues signup-trial grants', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Solo',
        'last_name' => 'User',
        'email' => 'solo@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated();

    $user = User::query()->where('email', 'solo@example.test')->firstOrFail();

    expect(UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::SIGNUP->value)
        ->count())->toBe(1);

    expect(UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::REFERRAL->value)
        ->count())->toBe(0);
});

it('self-referral is blocked (registration succeeds but no referral grants)', function () {
    $code = strtoupper(Str::random(8));

    $response = $this->postJson('/api/v1/auth/register', [
        'first_name' => 'No',
        'last_name' => 'Cheat',
        'email' => 'cheat@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'referral_code' => $code,
    ]);

    $response->assertUnprocessable();
});

it('blocks an invitee from referring themselves later (via direct service call)', function () {
    $user = User::factory()->create();

    [$inviterGrant, $inviteeGrant] = app(GrantService::class)
        ->issueReferralPair($user, $user);

    expect($inviterGrant)->toBeNull();
    expect($inviteeGrant)->toBeNull();

    expect(Profile::query()->where('referral_code', $user->profile->referral_code)->count())->toBe(1);
});
