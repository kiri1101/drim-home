<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function superAdmin(): User
{
    return User::factory()->withRole(UserRole::SuperAdmin->value)->create();
}

function roleNamed(string $name): Role
{
    return Role::query()->where('name', $name)->firstOrFail();
}

// --- The hierarchy ---

it('lets the superadmin through every admin route without holding the admin role', function () {
    // One change in hasRole() covers all 11 admin route groups and every policy,
    // because EnsureRole delegates to it.
    $owner = superAdmin();

    expect($owner->hasExactRole(UserRole::Admin->value))->toBeFalse();

    $this->actingAs($owner)->getJson('/api/v1/admin/users')->assertOk();
    $this->actingAs($owner)->getJson('/api/v1/admin/metrics/overview')->assertOk();
    $this->actingAs($owner)->getJson('/api/v1/admin/verifications')->assertOk();
});

it('does not let an admin through a superadmin-only check', function () {
    // The hierarchy is one-directional.
    $admin = User::factory()->withRole('admin')->create();

    expect($admin->hasRole(UserRole::SuperAdmin->value))->toBeFalse()
        ->and($admin->hasExactRole(UserRole::SuperAdmin->value))->toBeFalse();
});

it('distinguishes held roles from subsumed ones', function () {
    $owner = superAdmin();

    expect($owner->hasRole(UserRole::Admin->value))->toBeTrue()
        ->and($owner->hasExactRole(UserRole::Admin->value))->toBeFalse();
});

it('leaves ordinary roles unaffected by the hierarchy', function () {
    $agent = User::factory()->withRole('agent')->create();

    expect($agent->hasRole(UserRole::Agent->value))->toBeTrue()
        ->and($agent->hasRole(UserRole::Admin->value))->toBeFalse();
});

// --- Not assignable through the API ---

it('refuses to grant the superadmin role over the API', function () {
    // Eliminates the escalation rather than guarding it: an admin cannot promote
    // themselves or a colleague, whatever they send.
    $target = User::factory()->withRole('renter')->create();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->postJson("/api/v1/admin/users/{$target->uuid}/roles", [
            'role' => roleNamed(UserRole::SuperAdmin->value)->uuid,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'SUPERADMIN_NOT_ASSIGNABLE');

    expect($target->fresh()->hasExactRole(UserRole::SuperAdmin->value))->toBeFalse();
});

it('refuses to strip the superadmin role over the API', function () {
    $owner = superAdmin();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->deleteJson("/api/v1/admin/users/{$owner->uuid}/roles/".roleNamed(UserRole::SuperAdmin->value)->uuid)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'SUPERADMIN_NOT_ASSIGNABLE');

    expect($owner->fresh()->hasExactRole(UserRole::SuperAdmin->value))->toBeTrue();
});

// --- Not an administrable target ---

it('refuses to suspend the owner', function () {
    // The account that oversees the admins is the one that must stay reachable.
    $owner = superAdmin();

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->postJson("/api/v1/admin/users/{$owner->uuid}/suspend", ['reason' => 'Attempted takeover.'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'CANNOT_MODIFY_SUPERADMIN');
});

it('refuses to strip any role from the owner', function () {
    $owner = superAdmin();
    $owner->assignRole(UserRole::Agent->value);

    $this->actingAs(User::factory()->withRole('admin')->create())
        ->deleteJson("/api/v1/admin/users/{$owner->uuid}/roles/".roleNamed(UserRole::Agent->value)->uuid)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'CANNOT_MODIFY_SUPERADMIN');
});

// --- The last-administrator guard still counts real admins ---

it('does not count the owner as an administrator for the last-admin guard', function () {
    // The owner satisfies `admin` through the hierarchy but does not hold the
    // role, so they must not make the real administrator set look larger than it
    // is — otherwise the last genuine admin could be stripped.
    superAdmin();
    $lastAdmin = User::factory()->withRole('admin')->create();
    $other = User::factory()->withRole('admin')->create();

    $this->actingAs($other)
        ->deleteJson("/api/v1/admin/users/{$lastAdmin->uuid}/roles/".roleNamed(UserRole::Admin->value)->uuid)
        ->assertOk();

    // Now one real admin remains; the guard must fire.
    $this->actingAs($other)
        ->deleteJson("/api/v1/admin/users/{$other->uuid}/roles/".roleNamed(UserRole::Admin->value)->uuid)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'CANNOT_STRIP_LAST_ADMIN');
});

// --- The console door ---

it('grants the role from the console', function () {
    $user = User::factory()->create();

    $this->artisan('superadmin:designate', ['email' => $user->email])
        ->assertSuccessful();

    expect($user->fresh()->hasExactRole(UserRole::SuperAdmin->value))->toBeTrue();
});

it('warns before creating a second owner', function () {
    superAdmin();
    $user = User::factory()->create();

    $this->artisan('superadmin:designate', ['email' => $user->email])
        ->expectsConfirmation('Continue anyway?', 'no')
        ->assertFailed();

    expect($user->fresh()->hasExactRole(UserRole::SuperAdmin->value))->toBeFalse();
});

it('revokes from the console', function () {
    $owner = superAdmin();

    $this->artisan('superadmin:designate', ['email' => $owner->email, '--revoke' => true])
        ->assertSuccessful();

    expect($owner->fresh()->hasExactRole(UserRole::SuperAdmin->value))->toBeFalse();
});

it('fails on an unknown address', function () {
    $this->artisan('superadmin:designate', ['email' => 'nobody@example.test'])->assertFailed();
});
