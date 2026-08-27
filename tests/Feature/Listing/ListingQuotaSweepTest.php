<?php

declare(strict_types=1);

use App\Enums\GrantSource;
use App\Enums\MarketActivityStatus;
use App\Enums\SubscriptionStatus;
use App\Events\Subscriptions\SubscriptionExpiring;
use App\Models\MarketActivity;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use App\Notifications\ListingsUnpublishedNotification;
use App\Notifications\SubscriptionExpiringNotification;
use App\Services\Subscription\FeatureGateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

function sweepAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

/**
 * Listings sharing one property — MarketActivityFactory otherwise creates a
 * PropertyType per listing from a small faker pool with a unique index on it,
 * which collides at volume (it survived locally and failed in CI once already).
 *
 * @return Collection<int, MarketActivity>
 */
function sweepListings(User $agent, int $count, string $state = 'active'): Collection
{
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    return MarketActivity::factory()->{$state}()->count($count)->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);
}

function sweepGrant(User $agent, string $slug, int $days = 30): void
{
    UserGrant::factory()->create([
        'user_id' => $agent->id,
        'plan_id' => Plan::query()->where('slug', $slug)->firstOrFail()->id,
        'source' => GrantSource::MANUAL,
        'expires_at' => now()->addDays($days),
    ]);
}

function runSweep(): int
{
    return test()->artisan('listings:enforce-quota')->run();
}

function activeCount(User $agent): int
{
    return $agent->marketActivities()->where('status', MarketActivityStatus::ACTIVE->value)->count();
}

// ---- The core rule: over the limit loses everything -------------------------

it('returns every active listing to draft when an agent is over the allowance', function () {
    // Free allowance is 2. Three live listings means all three come down — not one.
    $agent = sweepAgent();
    $listings = sweepListings($agent, 3);

    runSweep();

    expect(activeCount($agent))->toBe(0)
        ->and($listings->every(fn (MarketActivity $l): bool => $l->fresh()->status === MarketActivityStatus::DRAFT))
        ->toBeTrue();
});

it('leaves an agent sitting exactly at the allowance alone', function () {
    $agent = sweepAgent();
    sweepListings($agent, 2);

    runSweep();

    expect(activeCount($agent))->toBe(2);
});

it('leaves an agent under the allowance alone', function () {
    $agent = sweepAgent();
    sweepListings($agent, 1);

    runSweep();

    expect(activeCount($agent))->toBe(1);
});

it('never sweeps an agent on an unlimited plan', function () {
    $agent = sweepAgent();
    sweepGrant($agent, 'agent-pro'); // max_active_listings = -1
    sweepListings($agent, 9);

    runSweep();

    expect(activeCount($agent))->toBe(9);
});

// ---- Both causes of the over-limit state -----------------------------------

it('sweeps an agent whose paid plan lapsed and grace closed', function () {
    $agent = sweepAgent();
    sweepGrant($agent, 'agent-pro');
    sweepListings($agent, 6);

    // Day 45: grant expired at 30, grace (7) closed at 37. Falls to the free floor.
    $this->travel(45)->days();
    app(FeatureGateService::class)->flush();

    runSweep();

    expect(activeCount($agent->fresh()))->toBe(0);
});

it('sweeps an agent after an admin lowers the allowance beneath them', function () {
    $agent = sweepAgent();
    sweepListings($agent, 2); // exactly at the seeded allowance — safe today

    $admin = User::factory()->withRole('admin')->create();
    $plan = Plan::query()->where('slug', 'agent-free')->firstOrFail();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/plans/{$plan->uuid}/features/max_active_listings", ['value' => 1])
        ->assertOk();

    runSweep();

    // The condition is "active > current limit", not "plan expired" — which is the
    // only form that covers an admin moving the line rather than a plan lapsing.
    expect(activeCount($agent))->toBe(0);
});

// ---- Idempotence, proven rather than assumed -------------------------------

it('does nothing on a second run, because the first left nobody over the limit', function () {
    $agent = sweepAgent();
    sweepListings($agent, 3);

    runSweep();
    $afterFirst = $agent->fresh()->marketActivities()->pluck('updated_at')->all();

    $this->travel(1)->minute();
    runSweep();

    Notification::assertSentToTimes($agent, ListingsUnpublishedNotification::class, 1);
    expect($agent->fresh()->marketActivities()->pluck('updated_at')->all())->toEqual($afterFirst);
});

// ---- Blast radius ----------------------------------------------------------

it('touches only the over-limit agent, not their neighbours', function () {
    $overLimit = sweepAgent();
    sweepListings($overLimit, 4);

    $withinLimit = sweepAgent();
    sweepListings($withinLimit, 2);

    runSweep();

    expect(activeCount($overLimit))->toBe(0)
        ->and(activeCount($withinLimit))->toBe(2);
});

it('leaves drafts and archived listings untouched', function () {
    $agent = sweepAgent();
    sweepListings($agent, 3);
    $drafts = sweepListings($agent, 2, 'draft');
    $archived = sweepListings($agent, 2, 'archived');

    runSweep();

    expect($drafts->every(fn (MarketActivity $l): bool => $l->fresh()->status === MarketActivityStatus::DRAFT))->toBeTrue()
        ->and($archived->every(fn (MarketActivity $l): bool => $l->fresh()->status === MarketActivityStatus::ARCHIVED))->toBeTrue();
});

// ---- Telling the agent -----------------------------------------------------

it('tells the agent what came down and what they are now allowed', function () {
    $agent = sweepAgent();
    sweepListings($agent, 5);

    runSweep();

    Notification::assertSentTo($agent, ListingsUnpublishedNotification::class,
        function (ListingsUnpublishedNotification $notification) use ($agent): bool {
            // Mail-only and unregistered, like AgentPublishingRevokedNotification:
            // an event that pulls listings off the market must not be silenceable
            // by a notification preference.
            return $notification->via($agent) === ['mail']
                && $notification->unpublishedCount() === 5
                && $notification->allowance() === 2;
        });
});

it('notifies nobody when there is nothing to sweep', function () {
    $agent = sweepAgent();
    sweepListings($agent, 1);

    runSweep();

    Notification::assertNothingSent();
});

// ---- The command itself ----------------------------------------------------

it('reports how many agents it swept', function () {
    sweepListings(sweepAgent(), 3);
    sweepListings(sweepAgent(), 4);
    sweepListings(sweepAgent(), 1);

    $this->artisan('listings:enforce-quota')
        ->expectsOutputToContain('2')
        ->assertSuccessful();
});

// ---- The warning that makes the sweep defensible ---------------------------
//
// An agent losing three listings with no notice is harsh. The same agent warned
// three days earlier, who did nothing, is a different situation entirely. The
// expiry reminder already reaches the right people at roughly the right time, so
// it carries the warning rather than a new notification competing with it.

it('warns an expiring agent how many listings they are about to lose', function () {
    $agent = sweepAgent();
    sweepGrant($agent, 'agent-pro');
    sweepListings($agent, 5);

    $subscription = UserSubscription::factory()->create([
        'user_id' => $agent->id,
        'plan_id' => Plan::query()->where('slug', 'agent-pro')->firstOrFail()->id,
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now(),
        'ends_at' => now()->addDays(2),
    ]);

    SubscriptionExpiring::dispatch($subscription, 2);

    $notification = new SubscriptionExpiringNotification($subscription, 2);

    // 5 live, free allowance 2 — all 5 come down, so that is the number to state.
    expect($notification->toArray($agent)['listings_at_risk'])->toBe(5);
});

it('omits the risk figure for an agent who would lose nothing', function () {
    $agent = sweepAgent();
    sweepGrant($agent, 'agent-pro');
    sweepListings($agent, 2); // within the free allowance already

    $subscription = UserSubscription::factory()->create([
        'user_id' => $agent->id,
        'plan_id' => Plan::query()->where('slug', 'agent-pro')->firstOrFail()->id,
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now(),
        'ends_at' => now()->addDays(2),
    ]);

    // A blanket warning is noise for the majority, who lose nothing.
    expect((new SubscriptionExpiringNotification($subscription, 2))->toArray($agent)['listings_at_risk'])
        ->toBe(0);
});

it('never warns a renter, who has no listing allowance at all', function () {
    $renter = User::factory()->withRole('renter')->create();

    $subscription = UserSubscription::factory()->create([
        'user_id' => $renter->id,
        'plan_id' => Plan::query()->where('slug', 'renter-explorer')->firstOrFail()->id,
        'status' => SubscriptionStatus::ACTIVE,
        'started_at' => now(),
        'ends_at' => now()->addDays(2),
    ]);

    expect((new SubscriptionExpiringNotification($subscription, 2))->toArray($renter)['listings_at_risk'])
        ->toBe(0);
});
