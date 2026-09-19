<?php

declare(strict_types=1);

use App\Models\MarketActivity;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * #133 (decision D3): three screens branch on account facts /auth/me did not
 * return. Sign-in & security needs to know whether there is a password to
 * change or one to set; Confirm email needs the address awaiting confirmation;
 * the agent home needs to know whether listings can go live, and why not.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

function meAs(User $user): array
{
    return test()->actingAs($user)->getJson('/api/v1/auth/me')->assertOk()->json('data');
}

// ---- has_password -------------------------------------------------------------

it('tells a password account it has a password', function () {
    expect(meAs(User::factory()->create())['has_password'])->toBeTrue();
});

it('tells a social-only account it has no password to change', function () {
    expect(meAs(User::factory()->social()->create())['has_password'])->toBeFalse();
});

// ---- pending_email ------------------------------------------------------------

it('returns the address awaiting confirmation', function () {
    $user = User::factory()->create();
    $user->forceFill(['pending_email' => 'new-address@example.test'])->save();

    expect(meAs($user)['pending_email'])->toBe('new-address@example.test');
});

it('returns null when no email change is pending', function () {
    expect(meAs(User::factory()->create())['pending_email'])->toBeNull();
});

it('never shows the pending address or password state to anyone else', function () {
    // Both are the owner's alone: a pending address becomes the login identity,
    // and whether an account has a password tells an attacker how to attack it.
    $agent = User::factory()->withRole('agent')->create();
    $agent->forceFill(['pending_email' => 'secret-next@example.test'])->save();
    $listing = MarketActivity::factory()->active()->create(['user_id' => $agent->id]);

    $body = $this->getJson("/api/v1/listings/{$listing->uuid}")->assertOk()->getContent();

    expect($body)->not->toContain('secret-next@example.test')
        ->and($body)->not->toContain('has_password')
        ->and($body)->not->toContain('pending_email');
});

// ---- publishing ---------------------------------------------------------------

it('has no publishing state for a renter', function () {
    expect(meAs(User::factory()->withRole('renter')->create())['publishing'])->toBeNull();
});

it('tells a new agent their listings wait on identity approval', function () {
    $agent = User::factory()->withRole('agent')->create();

    expect(meAs($agent)['publishing'])->toBe([
        'enabled' => false,
        'enabled_at' => null,
        'status' => 'awaiting_identity',
    ]);
});

it('tells an approved agent they can publish, and since when', function () {
    $agent = User::factory()->withRole('agent')->identityVerified()->publishingEnabled()->create();

    $publishing = meAs($agent)['publishing'];

    expect($publishing['enabled'])->toBeTrue()
        ->and($publishing['status'])->toBe('enabled')
        ->and($publishing['enabled_at'])->not->toBeNull();
});

it('tells an agent whose publishing an admin revoked that it is suspended', function () {
    // Revocation clears the same column that "never approved" leaves empty, so
    // only the identity check can tell the two apart. Driven through the real
    // revoke endpoint so the status tracks what revocation actually does.
    $admin = User::factory()->withRole('admin')->create();
    $agent = User::factory()->withRole('agent')->identityVerified()->publishingEnabled()->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/agents/{$agent->uuid}/publishing/revoke", ['reason' => 'Listings that do not appear to exist.'])
        ->assertOk();

    expect(meAs($agent->fresh())['publishing'])->toBe([
        'enabled' => false,
        'enabled_at' => null,
        'status' => 'suspended',
    ]);
});
