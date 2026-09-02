<?php

declare(strict_types=1);

use App\Enums\ProfileStatus;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

// ---- Listing & detail -------------------------------------------------------

it('rejects unauthenticated callers', function () {
    $this->getJson('/api/v1/admin/users')->assertUnauthorized();
});

it('forbids non-admin callers', function () {
    $renter = User::factory()->withRole('renter')->create();

    $this->actingAs($renter)
        ->getJson('/api/v1/admin/users')
        ->assertForbidden();
});

it('lists users with roles and status for an admin', function () {
    $admin = User::factory()->withRole('admin')->create();
    User::factory()->withRole('agent')->count(2)->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/users')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'email', 'status', 'is_suspended', 'identity_verified', 'roles']], 'meta']);
});

it('searches users by email', function () {
    $admin = User::factory()->withRole('admin')->create();
    User::factory()->create(['email' => 'findme@example.com']);
    User::factory()->create(['email' => 'other@example.com']);

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/users?search=findme')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.email', 'findme@example.com');
});

it('filters users by role', function () {
    $admin = User::factory()->withRole('admin')->create();
    User::factory()->withRole('agent')->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/users?role=agent')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('filters users by suspended status', function () {
    $admin = User::factory()->withRole('admin')->create();
    $suspended = User::factory()->create();
    $suspended->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/users?status=suspended')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $suspended->uuid);
});

it('shows full detail for a single user', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->withRole('agent')->create();

    $this->actingAs($admin)
        ->getJson("/api/v1/admin/users/{$target->uuid}")
        ->assertOk()
        ->assertJsonPath('data.id', $target->uuid)
        ->assertJsonPath('data.is_suspended', false);
});

// ---- Suspension -------------------------------------------------------------

it('suspends a user, revokes tokens, and writes an audit row', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    $target->createToken('phone');

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->uuid}/suspend", ['reason' => 'Scam reports'])
        ->assertOk()
        ->assertJsonPath('data.is_suspended', true);

    expect($target->fresh()->isSuspended())->toBeTrue()
        ->and($target->tokens()->count())->toBe(0);

    $log = AuditLog::query()->where('action', 'user.suspended')->sole();
    expect($log->actor_id)->toBe($admin->id)
        ->and($log->target_id)->toBe($target->id)
        ->and($log->metadata)->toBe(['reason' => 'Scam reports']);
});

it('refuses to let an admin suspend themselves', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$admin->uuid}/suspend")
        ->assertStatus(422)
        ->assertJsonPath('code', 'CANNOT_SUSPEND_SELF');
});

it('reactivates a suspended user', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    $target->profile->forceFill(['status' => ProfileStatus::SUSPENDED])->save();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->uuid}/reactivate")
        ->assertOk()
        ->assertJsonPath('data.is_suspended', false);

    expect($target->fresh()->isSuspended())->toBeFalse();
    expect(AuditLog::query()->where('action', 'user.reactivated')->count())->toBe(1);
});

// ---- Role management --------------------------------------------------------

it('assigns a role and audits it', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->withRole('renter')->create();
    $agentRole = Role::query()->where('name', 'agent')->firstOrFail();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->uuid}/roles", ['role' => $agentRole->uuid])
        ->assertOk();

    expect($target->fresh()->hasRole('agent'))->toBeTrue();
    expect(AuditLog::query()->where('action', 'user.role_assigned')->count())->toBe(1);
});

it('strips a role and audits it', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->withRole('agent')->create();
    $agentRole = Role::query()->where('name', 'agent')->firstOrFail();

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/users/{$target->uuid}/roles/{$agentRole->uuid}")
        ->assertOk();

    expect($target->fresh()->hasRole('agent'))->toBeFalse();
    expect(AuditLog::query()->where('action', 'user.role_stripped')->count())->toBe(1);
});

it('blocks removing the last administrator', function () {
    $admin = User::factory()->withRole('admin')->create();
    $adminRole = Role::query()->where('name', 'admin')->firstOrFail();

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/users/{$admin->uuid}/roles/{$adminRole->uuid}")
        ->assertStatus(422)
        ->assertJsonPath('code', 'CANNOT_STRIP_LAST_ADMIN');

    expect($admin->fresh()->hasRole('admin'))->toBeTrue();
});

it('blocks an admin from demoting themselves while other admins remain', function () {
    $admin = User::factory()->withRole('admin')->create();
    User::factory()->withRole('admin')->create();
    $adminRole = Role::query()->where('name', 'admin')->firstOrFail();

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/users/{$admin->uuid}/roles/{$adminRole->uuid}")
        ->assertStatus(422)
        ->assertJsonPath('code', 'CANNOT_SELF_DEMOTE');
});

it('lets an admin strip another admins role when others remain', function () {
    $admin = User::factory()->withRole('admin')->create();
    $otherAdmin = User::factory()->withRole('admin')->create();
    $adminRole = Role::query()->where('name', 'admin')->firstOrFail();

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/users/{$otherAdmin->uuid}/roles/{$adminRole->uuid}")
        ->assertOk();

    expect($otherAdmin->fresh()->hasRole('admin'))->toBeFalse();
});

// ---- Search semantics after the trigram rewrite (#34) ------------------------

it('matches a first and last name typed together', function () {
    // Search now runs against one concatenated string, so a term spanning two
    // columns matches — which is how an admin actually types a name. The four
    // separate ILIKEs this replaced could never match it.
    $admin = User::factory()->withRole('admin')->create();
    User::factory()->create(['first_name' => 'Jane', 'last_name' => 'Doe']);
    User::factory()->create(['first_name' => 'John', 'last_name' => 'Smith']);

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/users?search=jane+doe')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('still finds a user who has no phone number', function () {
    /*
     * The one way the concatenation could fail silently: `NULL || 'x'` is NULL
     * in PostgreSQL, so without `coalesce(phone, '')` every phoneless user would
     * drop out of every search while the query still looked perfectly correct.
     */
    $admin = User::factory()->withRole('admin')->create();
    User::factory()->create(['email' => 'nophone@example.com', 'phone' => null]);

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/users?search=nophone')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.email', 'nophone@example.com');
});

it('treats LIKE wildcards in the search term as literal characters', function () {
    // Unescaped, a term containing % silently matches every user in the table.
    $admin = User::factory()->withRole('admin')->create();
    User::factory()->count(3)->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/users?search=%25')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
