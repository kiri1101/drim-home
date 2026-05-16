<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Models\User;
use App\Models\UserGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('issues a grant when called with valid user/plan/days/reason', function () {
    $user = User::factory()->create(['email' => 'recipient@example.test']);

    $this->artisan('grants:issue', [
        'user' => 'recipient@example.test',
        'plan' => 'agent-premium',
        'days' => 30,
        '--reason' => 'compensation for outage 2026-05-15',
    ])->assertSuccessful();

    $grant = UserGrant::query()
        ->where('user_id', $user->id)
        ->where('source', GrantSource::MANUAL->value)
        ->first();

    expect($grant)->not->toBeNull();
    expect($grant->reason)->toBe('compensation for outage 2026-05-15');
    expect($grant->plan->slug)->toBe('agent-premium');
});

it('records the granted_by user when --by is supplied', function () {
    $admin = User::factory()->create(['email' => 'admin@example.test']);
    $user = User::factory()->create(['email' => 'recipient@example.test']);

    $this->artisan('grants:issue', [
        'user' => 'recipient@example.test',
        'plan' => 'renter-premium',
        'days' => 14,
        '--reason' => 'manual upgrade',
        '--by' => 'admin@example.test',
    ])->assertSuccessful();

    $grant = UserGrant::query()->where('user_id', $user->id)->firstOrFail();

    expect($grant->granted_by)->toBe($admin->id);
});

it('fails when --reason is omitted', function () {
    User::factory()->create(['email' => 'recipient@example.test']);

    $this->artisan('grants:issue', [
        'user' => 'recipient@example.test',
        'plan' => 'agent-premium',
        'days' => 30,
    ])->assertFailed();
});

it('fails when days is zero or negative', function () {
    User::factory()->create(['email' => 'recipient@example.test']);

    $this->artisan('grants:issue', [
        'user' => 'recipient@example.test',
        'plan' => 'agent-premium',
        'days' => 0,
        '--reason' => 'test',
    ])->assertFailed();
});

it('fails when the user identifier does not resolve', function () {
    $this->artisan('grants:issue', [
        'user' => 'nobody@example.test',
        'plan' => 'agent-premium',
        'days' => 30,
        '--reason' => 'test',
    ])->assertFailed();
});

it('fails when the plan identifier does not resolve', function () {
    User::factory()->create(['email' => 'recipient@example.test']);

    $this->artisan('grants:issue', [
        'user' => 'recipient@example.test',
        'plan' => 'no-such-plan',
        'days' => 30,
        '--reason' => 'test',
    ])->assertFailed();
});

it('accepts user UUID as identifier', function () {
    $user = User::factory()->create();

    $this->artisan('grants:issue', [
        'user' => $user->uuid,
        'plan' => 'agent-premium',
        'days' => 30,
        '--reason' => 'uuid lookup',
    ])->assertSuccessful();

    expect(UserGrant::query()->where('user_id', $user->id)->count())->toBe(1);
});
