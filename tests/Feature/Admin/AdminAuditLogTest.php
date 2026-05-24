<?php

declare(strict_types=1);

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\Admin\AdminAuditService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('records an audit row with admin, action, target and metadata', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();

    $log = app(AdminAuditService::class)->record(
        $admin,
        'user.suspended',
        $target,
        ['reason' => 'Repeated scam reports'],
    );

    expect($log->admin_id)->toBe($admin->id)
        ->and($log->action)->toBe('user.suspended')
        ->and($log->target_type)->toBe(User::class)
        ->and($log->target_id)->toBe($target->id)
        ->and($log->metadata)->toBe(['reason' => 'Repeated scam reports']);
});

it('stores null metadata when none is given', function () {
    $admin = User::factory()->withRole('admin')->create();

    $log = app(AdminAuditService::class)->record($admin, 'setting.updated');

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

it('lists audit logs newest first for an admin', function () {
    $admin = User::factory()->withRole('admin')->create();
    AdminAuditLog::factory()->count(3)->create(['admin_id' => $admin->id]);

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/audit-logs')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.action', 'user.suspended');
});

it('filters audit logs by action', function () {
    $admin = User::factory()->withRole('admin')->create();
    AdminAuditLog::factory()->create(['admin_id' => $admin->id, 'action' => 'user.suspended']);
    AdminAuditLog::factory()->create(['admin_id' => $admin->id, 'action' => 'grant.issued']);

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/audit-logs?action=grant.issued')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.action', 'grant.issued');
});

it('serializes a polymorphic target as type and uuid', function () {
    $admin = User::factory()->withRole('admin')->create();
    $target = User::factory()->create();
    AdminAuditLog::factory()->forTarget($target)->create(['admin_id' => $admin->id]);

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/audit-logs')
        ->assertOk()
        ->assertJsonPath('data.0.target.type', 'User')
        ->assertJsonPath('data.0.target.id', $target->uuid);
});
