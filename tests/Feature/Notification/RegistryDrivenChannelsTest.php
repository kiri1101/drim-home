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

// ---- The registry now decides ----------------------------------------------

it('sends a registered notification wherever the registry says', function () {
    $user = channelUser();
    setChannels('profile_completed', ['database', 'mail']);

    $channels = (new ProfileCompletedNotification)->via($user);

    expect($channels)->toBe(['database', 'mail']);
});

it('adds push without touching a line of code', function () {
    /*
     * The whole point: enabling push on a notification type is an admin config
     * change, not a deploy. `default_channels` had existed since Phase 12.5 with
     * nothing reading it.
     */
    $user = channelUser();
    setChannels('profile_completed', ['database', 'webpush']);

    expect((new ProfileCompletedNotification)->via($user))
        ->toBe(['database', WebPushChannel::class]);
});

it('respects an admin switching every channel off', function () {
    // Distinct from muting the type: the type stays active and visible, it just
    // has nowhere to go. A real decision, so it is honoured rather than
    // second-guessed into a default.
    $user = channelUser();
    setChannels('profile_completed', []);

    expect((new ProfileCompletedNotification)->via($user))->toBe([]);
});

it('ignores a channel nobody implements', function () {
    // Belt and braces behind the request-level validation: a value that reached
    // the column some other way must be dropped, not passed to the notifier.
    $user = channelUser();
    setChannels('profile_completed', ['database', 'carrier_pigeon']);

    expect((new ProfileCompletedNotification)->via($user))->toBe(['database']);
});

// ---- What the registry must never reach -------------------------------------

it('leaves account-critical mail out of the registry’s reach', function () {
    /*
     * These notifications declare their own via() and are deliberately absent
     * from the registry. An event that stops an agent trading must not be
     * silenceable by a preference — so "has an explicit via()" and "is not
     * configurable" are the same fact, enforced by the language.
     */
    $user = channelUser();

    expect((new AgentPublishingRevokedNotification('Fraud.', 3))->via($user))->toBe(['mail'])
        ->and((new ListingsUnpublishedNotification(3, 2))->via($user))->toBe(['mail']);
});

it('cannot be silenced by adding a registry row for it', function () {
    // Even if someone registers a key matching one of them, the class-level
    // override wins because via() is never inherited.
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

// ---- The admin surface ------------------------------------------------------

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

    // Accepting it would store a type that looks configured and sends nothing.
    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/notification-types/{$type->uuid}", [
            'default_channels' => ['database', 'telegram'],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('default_channels.1');
});

// ---- The seeder must stop reverting operator configuration (#105) -----------

it('does not revert an admin’s channel choice when the seeder re-runs', function () {
    setChannels('subscription_expiring', ['database', 'webpush']);

    $this->seed(NotificationTypeSeeder::class);

    // The clobbering bug: a deploy that seeds used to silently reset this, with
    // no error and no log line.
    expect(NotificationType::query()->where('key', 'subscription_expiring')->value('default_channels'))
        ->toBe(['database', 'webpush']);
});

it('does not un-mute a type an admin switched off', function () {
    NotificationType::query()->where('key', 'review_milestone')->update(['is_active' => false]);

    $this->seed(NotificationTypeSeeder::class);

    expect(NotificationType::query()->where('key', 'review_milestone')->value('is_active'))->toBeFalse();
});

it('still corrects the copy it owns', function () {
    // The split is by owner, not a blanket freeze: identity columns are still the
    // seeder's to fix, which is how a typo'd label gets shipped.
    NotificationType::query()->where('key', 'visit_no_show')->update(['name' => 'Typo']);

    $this->seed(NotificationTypeSeeder::class);

    expect(NotificationType::query()->where('key', 'visit_no_show')->value('name'))->toBe('Visit no-show');
});

// ---- The memo -----------------------------------------------------------------

it('reads a type once per scope rather than once per question', function () {
    $registry = app(NotificationTypeRegistry::class);

    $registry->find('profile_completed');
    NotificationType::query()->where('key', 'profile_completed')->update(['name' => 'Changed']);

    // Memoized within the request or job; a long-lived worker gets a fresh
    // instance per job, which is why the binding is scoped and not a singleton.
    expect($registry->find('profile_completed')->name)->not->toBe('Changed');

    $registry->forget();
    expect($registry->find('profile_completed')->name)->toBe('Changed');
});

// ---- End to end ---------------------------------------------------------------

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
