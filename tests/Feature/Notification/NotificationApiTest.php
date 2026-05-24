<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\IdentityVerifiedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('rejects unauthenticated callers', function () {
    $this->getJson('/api/v1/notifications')->assertUnauthorized();
});

it('lists the user notifications newest first with an unread count', function () {
    $user = User::factory()->create();

    $this->travelTo(now()->subMinutes(5), fn () => $user->notify(new IdentityVerifiedNotification));
    $user->notify(new IdentityVerifiedNotification);

    $response = $this->actingAs($user)
        ->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('unread_count', 2)
        ->assertJsonPath('data.0.type', 'identity_verified')
        ->assertJsonPath('data.0.is_read', false);

    // Newest first: the later notification leads.
    $newest = $user->notifications()->latest()->first();
    expect($response->json('data.0.id'))->toBe($newest->id);
});

it('filters to unread only when asked', function () {
    $user = User::factory()->create();
    $user->notify(new IdentityVerifiedNotification);
    $user->notify(new IdentityVerifiedNotification);

    // Mark one read.
    $user->notifications()->first()->markAsRead();

    $this->actingAs($user)
        ->getJson('/api/v1/notifications?unread_only=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('unread_count', 1);
});

it('paginates with per_page', function () {
    $user = User::factory()->create();
    foreach (range(1, 5) as $ignored) {
        $user->notify(new IdentityVerifiedNotification);
    }

    $this->actingAs($user)
        ->getJson('/api/v1/notifications?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 5);
});

it('only ever returns the callers own notifications', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $owner->notify(new IdentityVerifiedNotification);

    $this->actingAs($other)
        ->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('unread_count', 0);
});

it('marks a single notification read', function () {
    $user = User::factory()->create();
    $user->notify(new IdentityVerifiedNotification);
    $notification = $user->notifications()->first();

    $this->actingAs($user)
        ->postJson("/api/v1/notifications/{$notification->id}/read")
        ->assertOk()
        ->assertJsonPath('data.is_read', true);

    expect($user->unreadNotifications()->count())->toBe(0);
});

it('returns 404 when marking another users notification read', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $owner->notify(new IdentityVerifiedNotification);
    $notification = $owner->notifications()->first();

    $this->actingAs($other)
        ->postJson("/api/v1/notifications/{$notification->id}/read")
        ->assertNotFound();

    expect($owner->unreadNotifications()->count())->toBe(1);
});

it('marks all notifications read in one shot', function () {
    $user = User::factory()->create();
    $user->notify(new IdentityVerifiedNotification);
    $user->notify(new IdentityVerifiedNotification);
    $user->notify(new IdentityVerifiedNotification);

    $this->actingAs($user)
        ->postJson('/api/v1/notifications/read-all')
        ->assertOk()
        ->assertJsonPath('marked_read', 3);

    expect($user->unreadNotifications()->count())->toBe(0);
});
