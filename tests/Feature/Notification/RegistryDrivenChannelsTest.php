<?php

declare(strict_types=1);

use App\Enums\NotificationCategory;
use App\Enums\SubscriptionStatus;
use App\Models\NotificationType;
use App\Models\Plan;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserSubscription;
use App\Notifications\AgentPublishingRevokedNotification;
use App\Notifications\Channels\WebPushChannel;
use App\Notifications\ListingsUnpublishedNotification;
use App\Notifications\ProfileCompletedNotification;
use App\Notifications\SubscriptionExpiringNotification;
use App\Services\Notification\NotificationTypeRegistry;
use Database\Seeders\NotificationTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

function channelUser(): User
{
    return User::factory()->withRole('renter')->create();
}

function setChannels(string $key, array $channels): NotificationType
{
    return tap(NotificationType::query()->where('key', $key)->firstOrFail(), function (NotificationType $type) use ($channels): void {
        $type->update(['default_channels' => $channels]);
    });
}

it('sends a registered notification wherever the registry says', function () {
    $user = channelUser();
    setChannels('profile_completed', ['database', 'mail']);

    $channels = (new ProfileCompletedNotification)->via($user);

    expect($channels)->toBe(['database', 'mail']);
});

it('adds push without touching a line of code', function () {
    $user = channelUser();
    setChannels('profile_completed', ['database', 'webpush']);

    expect((new ProfileCompletedNotification)->via($user))
        ->toBe(['database', WebPushChannel::class]);
});

it('respects an admin switching every channel off', function () {
    $user = channelUser();
    setChannels('profile_completed', []);

    expect((new ProfileCompletedNotification)->via($user))->toBe([]);
});

it('ignores a channel nobody implements', function () {
    $user = channelUser();
    setChannels('profile_completed', ['database', 'carrier_pigeon']);

    expect((new ProfileCompletedNotification)->via($user))->toBe(['database']);
});

it('leaves account-critical mail out of the registry’s reach', function () {
    $user = channelUser();

    expect((new AgentPublishingRevokedNotification('Fraud.', 3))->via($user))->toBe(['mail'])
        ->and((new ListingsUnpublishedNotification(3, 2))->via($user))->toBe(['mail']);
});

it('cannot be silenced by adding a registry row for it', function () {
    $user = channelUser();

    NotificationType::query()->create([
        'key' => 'agent_publishing_revoked',
        'name' => 'Publishing revoked',
        'category' => NotificationCategory::Critical,
        'default_channels' => [],
        'is_active' => true,
    ]);

    expect((new AgentPublishingRevokedNotification('Fraud.', 3))->via($user))->toBe(['mail']);
});

it('lets an admin change a type’s channels', function () {
    $admin = User::factory()->withRole('admin')->create();
    $type = NotificationType::query()->where('key', 'subscription_expiring')->firstOrFail();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/notification-types/{$type->uuid}", [
            'default_channels' => ['database', 'webpush'],
        ])
        ->assertOk()
        ->assertJsonPath('data.default_channels', ['database', 'webpush']);

    expect($type->fresh()->default_channels)->toBe(['database', 'webpush']);
});

it('refuses a channel that does not exist', function () {
    $admin = User::factory()->withRole('admin')->create();
    $type = NotificationType::query()->where('key', 'subscription_expiring')->firstOrFail();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/notification-types/{$type->uuid}", [
            'default_channels' => ['database', 'telegram'],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('default_channels.1');
});

it('does not revert an admin’s channel choice when the seeder re-runs', function () {
    setChannels('subscription_expiring', ['database', 'webpush']);

    $this->seed(NotificationTypeSeeder::class);

    expect(NotificationType::query()->where('key', 'subscription_expiring')->value('default_channels'))
        ->toBe(['database', 'webpush']);
});

it('does not un-mute a type an admin switched off', function () {
    NotificationType::query()->where('key', 'review_milestone')->update(['is_active' => false]);

    $this->seed(NotificationTypeSeeder::class);

    expect(NotificationType::query()->where('key', 'review_milestone')->value('is_active'))->toBeFalse();
});

it('still corrects the copy it owns', function () {
    NotificationType::query()->where('key', 'visit_no_show')->update(['name' => 'Typo']);

    $this->seed(NotificationTypeSeeder::class);

    expect(NotificationType::query()->where('key', 'visit_no_show')->value('name'))->toBe('Visit no-show');
});

it('reads a type once per scope rather than once per question', function () {
    $registry = app(NotificationTypeRegistry::class);

    $registry->find('profile_completed');
    NotificationType::query()->where('key', 'profile_completed')->update(['name' => 'Changed']);

    expect($registry->find('profile_completed')->name)->not->toBe('Changed');

    $registry->forget();
    expect($registry->find('profile_completed')->name)->toBe('Changed');
});

it('delivers a push once an admin enables the channel', function () {
    $user = channelUser();
    PushSubscription::factory()->for($user)->create();

    config([
        'webpush.vapid.public_key' => 'BM1qGrKPTdEC6l1nLKRVBsRTVFcBpBUuGDoBLKgYlLp0F4gRe6b9Y1uK0kMCJcYnq0YlLb5rXBs3wS8p8Zk2Jhs',
        'webpush.vapid.private_key' => 'T9dPGCPYb3rXjPqUlDLpBQNBcVaTKmYCcbfFJ0OXhWo',
    ]);
    setChannels('subscription_expiring', ['database', 'webpush']);

    $subscription = UserSubscription::factory()->create([
        'user_id' => $user->id,
        'plan_id' => Plan::query()->where('slug', 'renter-explorer')->firstOrFail()->id,
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now(),
        'ends_at' => now()->addDays(3),
    ]);

    expect((new SubscriptionExpiringNotification($subscription, 3))->via($user))
        ->toBe(['database', WebPushChannel::class]);
});
