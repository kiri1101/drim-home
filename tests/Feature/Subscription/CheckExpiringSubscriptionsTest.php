<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Events\Subscriptions\SubscriptionExpiring;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function activeSub(User $user, Plan $plan, int $daysUntilEnd): UserSubscription
{
    return UserSubscription::factory()->create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now()->subDays(20),
        'ends_at' => now()->addDays($daysUntilEnd),
    ]);
}

it('dispatches SubscriptionExpiring for subs inside the window', function () {
    Event::fake([SubscriptionExpiring::class]);

    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'renter-explorer')->firstOrFail();
    $sub = activeSub($user, $plan, 2);

    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    Event::assertDispatched(SubscriptionExpiring::class, fn (SubscriptionExpiring $event): bool => $event->subscription->id === $sub->id);
});

it('leaves agents to the plan reminders', function () {
    Event::fake([SubscriptionExpiring::class]);

    activeSub(User::factory()->create(), Plan::query()->where('slug', 'agent-pro')->firstOrFail(), 2);
    activeSub(User::factory()->create(), Plan::query()->where('slug', 'renter-explorer')->firstOrFail(), 2);

    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    Event::assertDispatchedTimes(SubscriptionExpiring::class, 1);
});

it('ignores subs outside the default 3-day window', function () {
    Event::fake([SubscriptionExpiring::class]);

    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'renter-explorer')->firstOrFail();
    activeSub($user, $plan, 10);

    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    Event::assertNotDispatched(SubscriptionExpiring::class);
});

it('ignores expired subs', function () {
    Event::fake([SubscriptionExpiring::class]);

    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'renter-explorer')->firstOrFail();
    UserSubscription::factory()->create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now()->subDays(30),
        'ends_at' => now()->subDay(),
    ]);

    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    Event::assertNotDispatched(SubscriptionExpiring::class);
});

it('ignores cancelled subs', function () {
    Event::fake([SubscriptionExpiring::class]);

    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'renter-explorer')->firstOrFail();
    UserSubscription::factory()->cancelled()->create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'started_at' => now()->subDays(10),
        'ends_at' => now()->addDays(2),
    ]);

    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    Event::assertNotDispatched(SubscriptionExpiring::class);
});

it('respects a custom --days window', function () {
    Event::fake([SubscriptionExpiring::class]);

    $user = User::factory()->create();
    $plan = Plan::query()->where('slug', 'renter-explorer')->firstOrFail();
    activeSub($user, $plan, 5);

    $this->artisan('subscriptions:check-expiring', ['--days' => 7])->assertSuccessful();

    Event::assertDispatched(SubscriptionExpiring::class);
});

it('rejects non-positive --days values', function () {
    Event::fake([SubscriptionExpiring::class]);

    $this->artisan('subscriptions:check-expiring', ['--days' => 0])->assertFailed();
});

it('dispatches one event per matching subscription', function () {
    Event::fake([SubscriptionExpiring::class]);

    $plan = Plan::query()->where('slug', 'renter-explorer')->firstOrFail();
    activeSub(User::factory()->create(), $plan, 1);
    activeSub(User::factory()->create(), $plan, 2);
    activeSub(User::factory()->create(), $plan, 3);

    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    Event::assertDispatchedTimes(SubscriptionExpiring::class, 3);
});
