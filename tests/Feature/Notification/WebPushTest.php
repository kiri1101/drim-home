<?php

declare(strict_types=1);

use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Notifications\Messages\WebPushMessage;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Minishlink\WebPush\WebPush;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);

    config([
        'webpush.vapid.subject' => 'mailto:test@drymhome.cm',
        'webpush.vapid.public_key' => 'BM1qGrKPTdEC6l1nLKRVBsRTVFcBpBUuGDoBLKgYlLp0F4gRe6b9Y1uK0kMCJcYnq0YlLb5rXBs3wS8p8Zk2Jhs',
        'webpush.vapid.private_key' => 'T9dPGCPYb3rXjPqUlDLpBQNBcVaTKmYCcbfFJ0OXhWo',
    ]);
});

function pushUser(): User
{
    return User::factory()->withRole('renter')->create();
}

function subscribe(User $user, array $overrides = []): PushSubscription
{
    return PushSubscription::factory()->for($user)->create($overrides);
}

function subscribePayload(array $overrides = []): array
{
    return array_merge([
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.bin2hex(random_bytes(16)),
        'public_key' => 'BLc4xRzKlKORKWlbdgFaBrrPK3ydWAHo4M0gs0i1oEKgPpWG5tzHrjybQmVMPPo4hLHTiKHqhLLPYvUiwzuXQnI',
        'auth_token' => 'PUgw0hLnJC7VHVrOsLzqPQ',
    ], $overrides);
}

it('registers a subscription for the signed-in user', function () {
    $user = pushUser();

    $this->actingAs($user)
        ->postJson('/api/v1/push-subscriptions', subscribePayload())
        ->assertCreated();

    expect($user->pushSubscriptions()->count())->toBe(1);
});

it('refuses an anonymous subscription', function () {
    $this->postJson('/api/v1/push-subscriptions', subscribePayload())->assertUnauthorized();
});

it('validates the keys a browser must supply', function () {
    $this->actingAs(pushUser())
        ->postJson('/api/v1/push-subscriptions', ['endpoint' => 'not-a-url'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['endpoint', 'public_key', 'auth_token']);
});

it('re-registering the same device updates rather than duplicating', function () {
    $user = pushUser();
    $payload = subscribePayload();

    $this->actingAs($user)->postJson('/api/v1/push-subscriptions', $payload)->assertCreated();
    $this->actingAs($user)->postJson('/api/v1/push-subscriptions', $payload)->assertCreated();

    expect($user->pushSubscriptions()->count())->toBe(1);
});

it('moves an endpoint to whoever registered it last', function () {
    $first = pushUser();
    $second = pushUser();
    $payload = subscribePayload();

    $this->actingAs($first)->postJson('/api/v1/push-subscriptions', $payload)->assertCreated();
    $this->actingAs($second)->postJson('/api/v1/push-subscriptions', $payload)->assertCreated();

    expect($first->pushSubscriptions()->count())->toBe(0)
        ->and($second->pushSubscriptions()->count())->toBe(1);
});

it('lets a user remove their own device', function () {
    $user = pushUser();
    $subscription = subscribe($user);

    $this->actingAs($user)
        ->deleteJson('/api/v1/push-subscriptions', ['endpoint' => $subscription->endpoint])
        ->assertNoContent();

    expect($user->pushSubscriptions()->count())->toBe(0);
});

it('will not let one user remove another user’s device', function () {
    $owner = pushUser();
    $subscription = subscribe($owner);

    $this->actingAs(pushUser())
        ->deleteJson('/api/v1/push-subscriptions', ['endpoint' => $subscription->endpoint])
        ->assertNoContent();

    expect($owner->pushSubscriptions()->count())->toBe(1);
});

it('sends one message per registered device', function () {
    $user = pushUser();
    subscribe($user);
    subscribe($user);

    $sent = [];
    $this->mock(WebPush::class, function ($mock) use (&$sent): void {
        $mock->shouldReceive('queueNotification')->twice()
            ->andReturnUsing(function ($subscription, $payload) use (&$sent): void {
                $sent[] = $payload;
            });
        $mock->shouldReceive('flush')->once()->andReturnUsing(fn () => yield from []);
    });

    app(WebPushChannel::class)->send($user, new TestPushNotification);

    expect($sent)->toHaveCount(2);
});

it('emits the declarative shape so one payload serves Safari and Chrome', function () {
    $user = pushUser();
    subscribe($user);

    $captured = null;
    $this->mock(WebPush::class, function ($mock) use (&$captured): void {
        $mock->shouldReceive('queueNotification')->once()
            ->andReturnUsing(function ($subscription, $payload) use (&$captured): void {
                $captured = json_decode($payload, true);
            });
        $mock->shouldReceive('flush')->once()->andReturnUsing(fn () => yield from []);
    });

    app(WebPushChannel::class)->send($user, new TestPushNotification);

    expect($captured['web_push'])->toBe(8030)
        ->and($captured['notification']['title'])->toBe('Your plan expires in 3 days')
        ->and($captured['notification']['navigate'])->toContain('/subscriptions');
});

it('does nothing when the user has no devices', function () {
    $this->mock(WebPush::class, function ($mock): void {
        $mock->shouldNotReceive('queueNotification');
        $mock->shouldNotReceive('flush');
    });

    app(WebPushChannel::class)->send(pushUser(), new TestPushNotification);

    expect(PushSubscription::query()->count())->toBe(0);
});

it('does nothing when VAPID is not configured', function () {
    config(['webpush.vapid.public_key' => '', 'webpush.vapid.private_key' => '']);

    $user = pushUser();
    subscribe($user);

    app(WebPushChannel::class)->send($user, new TestPushNotification);

    expect($user->pushSubscriptions()->count())->toBe(1);
});

it('deletes a subscription the push service says is gone', function () {
    $user = pushUser();
    $subscription = subscribe($user);

    $this->mock(WebPush::class, function ($mock) use ($subscription): void {
        $mock->shouldReceive('queueNotification')->once();
        $mock->shouldReceive('flush')->once()->andReturnUsing(
            fn () => yield fakeReport($subscription->endpoint, expired: true)
        );
    });

    app(WebPushChannel::class)->send($user, new TestPushNotification);

    expect(PushSubscription::query()->count())->toBe(0);
});

it('keeps a subscription that merely failed to deliver', function () {
    $user = pushUser();
    $subscription = subscribe($user);

    $this->mock(WebPush::class, function ($mock) use ($subscription): void {
        $mock->shouldReceive('queueNotification')->once();
        $mock->shouldReceive('flush')->once()->andReturnUsing(
            fn () => yield fakeReport($subscription->endpoint, expired: false)
        );
    });

    app(WebPushChannel::class)->send($user, new TestPushNotification);

    expect(PushSubscription::query()->count())->toBe(1);
});

function fakeReport(string $endpoint, bool $expired): object
{
    return new class($endpoint, $expired)
    {
        public function __construct(private string $endpoint, private bool $expired) {}

        public function isSuccess(): bool
        {
            return false;
        }

        public function isSubscriptionExpired(): bool
        {
            return $this->expired;
        }

        public function getEndpoint(): string
        {
            return $this->endpoint;
        }

        public function getReason(): string
        {
            return $this->expired ? 'Gone' : 'Service Unavailable';
        }
    };
}

class TestPushNotification extends Notification
{
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable): WebPushMessage
    {
        return new WebPushMessage(
            title: 'Your plan expires in 3 days',
            body: 'Renew to keep your listings live.',
            path: '/subscriptions',
            tag: 'subscription_expiring',
        );
    }
}
