<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('records an audit row with admin, action, target and metadata', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();

    $log = app(AuditService::class)->record(
        $admin,
        'user.suspended',
        $target,
        ['reason' => 'Repeated scam reports'],
    );

    expect($log->actor_id)->toBe($admin->id)
        ->and($log->action)->toBe('user.suspended')
        ->and($log->target_type)->toBe(User::class)
        ->and($log->target_id)->toBe($target->id)
        ->and($log->metadata)->toBe(['reason' => 'Repeated scam reports']);
});

it('stores null metadata when none is given', function () {
    $admin = User::factory()->withRole('admin')->create();

    $log = app(AuditService::class)->record($admin, 'setting.updated');

    expect($log->metadata)->toBeNull()
        ->and($log->target_type)->toBeNull();
});

it('rejects unauthenticated callers on the audit log endpoint', function () {
    $this->getJson('/api/v1/admin/audit-logs')->assertUnauthorized();
});

it('forbids non-admin callers', function () {
    $renter = User::factory()->withRole('renter')->create();

    $this->actingAs($renter)
        ->getJson('/api/v1/admin/audit-logs')
        ->assertForbidden();
});

it('refuses an ordinary admin — separation of duties', function () {
    // The trail records what administrators do, so administrators must not be its
    // audience. An audit log reviewed by the people it watches is a formality.
    $this->actingAs(User::factory()->withRole('admin')->create())
        ->getJson('/api/v1/admin/audit-logs')
        ->assertForbidden();
});

it('lists audit logs newest first for the owner', function () {
    $admin = User::factory()->withRole('admin')->create();
    AuditLog::factory()->count(3)->create(['actor_id' => $admin->id]);

    $this->actingAs(User::factory()->withRole('superadmin')->create())
        ->getJson('/api/v1/admin/audit-logs')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.action', 'user.suspended');
});

it('filters audit logs by action', function () {
    $admin = User::factory()->withRole('admin')->create();
    AuditLog::factory()->create(['actor_id' => $admin->id, 'action' => 'user.suspended']);
    AuditLog::factory()->create(['actor_id' => $admin->id, 'action' => 'grant.issued']);

    $this->actingAs(User::factory()->withRole('superadmin')->create())
        ->getJson('/api/v1/admin/audit-logs?action=grant.issued')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.action', 'grant.issued');
});

it('serializes a polymorphic target as type and uuid', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    AuditLog::factory()->forTarget($target)->create(['actor_id' => $admin->id]);

    $this->actingAs(User::factory()->withRole('superadmin')->create())
        ->getJson('/api/v1/admin/audit-logs')
        ->assertOk()
        ->assertJsonPath('data.0.target.type', 'User')
        ->assertJsonPath('data.0.target.id', $target->uuid);
});

it('records an account-security event with the account holder as actor', function () {
    // The trail is no longer admin-only. "When did this address change, and to
    // what" is the first question in a suspected takeover, and nothing recorded it.
    $user = User::factory()->create();

    app(AuditService::class)->record($user, 'account.email_changed', $user, [
        'from' => 'old@example.test',
        'to' => 'new@example.test',
    ]);

    $log = AuditLog::query()->where('action', 'account.email_changed')->firstOrFail();

    expect($log->actor_id)->toBe($user->id)
        ->and($log->metadata['to'])->toBe('new@example.test');
});

it('accepts an event with no actor behind it', function () {
    // Scheduled sweeps and rate-limiter trips have no human to attribute.
    $log = app(AuditService::class)->record(null, 'account.password_reset');

    expect($log->actor_id)->toBeNull();
});
