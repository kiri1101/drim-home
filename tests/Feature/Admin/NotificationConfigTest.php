<?php

declare(strict_types=1);

use App\Events\Grants\IdentityVerified;
use App\Models\AdminAuditLog;
use App\Models\NotificationType;
use App\Models\User;
use App\Models\UserNotificationPreference;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

// ---- Delivery gate (the listener retrofit) ----------------------------------

it('still delivers when nothing is muted or disabled', function () {
    $user = User::factory()->create();

    event(new IdentityVerified($user));

    expect($user->notifications()->where('type', 'identity_verified')->count())->toBe(1);
});

it('suppresses a notification the user has muted', function () {
    $user = User::factory()->create();
    $type = NotificationType::query()->where('key', 'identity_verified')->firstOrFail();
    UserNotificationPreference::query()->create([
        'user_id' => $user->id,
        'notification_type_id' => $type->id,
        'is_muted' => true,
    ]);

    event(new IdentityVerified($user));

    expect($user->notifications()->where('type', 'identity_verified')->count())->toBe(0);
});

it('suppresses a notification type an admin has globally disabled', function () {
    $user = User::factory()->create();
    NotificationType::query()->where('key', 'identity_verified')->update(['is_active' => false]);

    event(new IdentityVerified($user));

    expect($user->notifications()->where('type', 'identity_verified')->count())->toBe(0);
});

// ---- User preferences -------------------------------------------------------

it('rejects unauthenticated callers on preferences', function () {
    $this->getJson('/api/v1/notification-preferences')->assertUnauthorized();
});

it('lists active notification types with mute state', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/v1/notification-preferences')
        ->assertOk()
        ->assertJsonCount(8, 'data')
        ->assertJsonStructure(['data' => [['key', 'name', 'category', 'is_mutable', 'is_muted']]]);
});

it('mutes a notification type for the caller', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->putJson('/api/v1/notification-preferences/identity_verified', ['is_muted' => true])
        ->assertOk()
        ->assertJsonPath('data.is_muted', true);

    $type = NotificationType::query()->where('key', 'identity_verified')->firstOrFail();
    expect(UserNotificationPreference::query()
        ->where('user_id', $user->id)
        ->where('notification_type_id', $type->id)
        ->value('is_muted'))->toBeTrue();
});

it('refuses to mute a critical (security) notification type', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->putJson('/api/v1/notification-preferences/login_from_new_device', ['is_muted' => true])
        ->assertStatus(422)
        ->assertJsonPath('code', 'NOTIFICATION_TYPE_NOT_MUTABLE');
});

// ---- Admin registry ---------------------------------------------------------

it('forbids non-admin callers on the registry', function () {
    $renter = User::factory()->withRole('renter')->create();

    $this->actingAs($renter)
        ->getJson('/api/v1/admin/notification-types')
        ->assertForbidden();
});

it('lists all notification types for an admin', function () {
    $admin = User::factory()->withRole('admin')->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/notification-types')
        ->assertOk()
        ->assertJsonCount(8, 'data');
});

it('disables a notification type and audits it', function () {
    $admin = User::factory()->withRole('admin')->create();
    $type = NotificationType::query()->where('key', 'review_milestone')->firstOrFail();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/notification-types/{$type->uuid}", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($type->fresh()->is_active)->toBeFalse();

    $log = AdminAuditLog::query()->where('action', 'notification_type.updated')->sole();
    expect($log->target_id)->toBe($type->id);
});
