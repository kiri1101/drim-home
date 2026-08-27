<?php

declare(strict_types=1);

use App\Enums\PlanAudience;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Subscription\FeatureGateService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

function expiryPlan(string $slug = 'agent-pro'): Plan
{
    return Plan::query()->where('slug', $slug)->firstOrFail();
}

function subscriptionEnding(User $user, string $endsAt, SubscriptionStatus $status = SubscriptionStatus::ACTIVE, string $slug = 'agent-pro'): UserSubscription
{
    return UserSubscription::factory()->create([
        'user_id' => $user->id,
        'plan_id' => expiryPlan($slug)->id,
        'status' => $status,
        'started_at' => now()->subDays(60),
        'ends_at' => $endsAt,
    ]);
}

function runExpirySweep(): int
{
    return test()->artisan('subscriptions:expire-lapsed')->run();
}

// ---- The transition itself -------------------------------------------------

it('flips a subscription past its end date to expired', function () {
    $sub = subscriptionEnding(User::factory()->create(), now()->subDay()->toDateTimeString());

    runExpirySweep();

    expect($sub->fresh()->status)->toBe(SubscriptionStatus::EXPIRED);
});

it('leaves a subscription that has not ended alone', function () {
    $sub = subscriptionEnding(User::factory()->create(), now()->addDays(5)->toDateTimeString());

    runExpirySweep();

    expect($sub->fresh()->status)->toBe(SubscriptionStatus::ACTIVE);
});

it('is idempotent — a second run changes nothing', function () {
    $sub = subscriptionEnding(User::factory()->create(), now()->subDays(3)->toDateTimeString());

    runExpirySweep();
    $afterFirst = $sub->fresh()->updated_at;

    $this->travel(1)->minute();
    runExpirySweep();

    expect($sub->fresh()->updated_at->toIso8601String())->toBe($afterFirst->toIso8601String());
});

it('never overwrites a cancelled subscription', function () {
    // Cancellation is a deliberate act with its own timestamp. A lapsed-date sweep
    // must not rewrite that history into the blander "expired".
    $sub = subscriptionEnding(
        User::factory()->create(),
        now()->subDays(3)->toDateTimeString(),
        SubscriptionStatus::CANCELLED,
    );

    runExpirySweep();

    expect($sub->fresh()->status)->toBe(SubscriptionStatus::CANCELLED);
});

// ---- The regression this whole change hinges on ----------------------------

it('does not disturb the grace window when it flips a row', function () {
    /*
     * The reason flipping status is safe at all: resolveMostRecentlyExpired()
     * filters purely on time and never reads `status`. If that ever changes, the
     * sweep would silently end everyone's grace period early — entitlements
     * vanishing a week before they should, with nothing in the logs.
     *
     * grace_days defaults to 7, so a subscription that ended 2 days ago is inside it.
     */
    $user = User::factory()->create();
    subscriptionEnding($user, now()->subDays(2)->toDateTimeString());

    $gate = app(FeatureGateService::class);
    expect($gate->effectivePlan($user, PlanAudience::AGENT)?->slug)->toBe('agent-pro')
        ->and($gate->isInGracePeriod($user, PlanAudience::AGENT))->toBeTrue();

    runExpirySweep();
    $gate->flush();

    expect($gate->effectivePlan($user, PlanAudience::AGENT)?->slug)->toBe('agent-pro')
        ->and($gate->isInGracePeriod($user, PlanAudience::AGENT))->toBeTrue();
});

it('still resolves no plan once grace has closed, expired or not', function () {
    $user = User::factory()->create();
    subscriptionEnding($user, now()->subDays(30)->toDateTimeString());

    runExpirySweep();
    app(FeatureGateService::class)->flush();

    expect(app(FeatureGateService::class)->effectivePlan($user, PlanAudience::AGENT))->toBeNull();
});

// ---- The metric the dead state was corrupting ------------------------------

it('stops counting lapsed subscriptions as active, without waiting for the sweep', function () {
    // QUAL-9: the metric counted status=ACTIVE with no date guard, so every
    // subscription ever sold stayed "active" forever. Making it time-correct means
    // the number is right between sweeps too, not only after one has run.
    $admin = User::factory()->withRole('admin')->create();
    subscriptionEnding(User::factory()->create(), now()->subDays(10)->toDateTimeString());
    subscriptionEnding(User::factory()->create(), now()->addDays(10)->toDateTimeString());

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/metrics/overview')
        ->assertOk()
        ->assertJsonPath('data.subscriptions.active', 1);
});

// ---- The command ------------------------------------------------------------

it('reports how many subscriptions it expired', function () {
    subscriptionEnding(User::factory()->create(), now()->subDay()->toDateTimeString());
    subscriptionEnding(User::factory()->create(), now()->subDays(4)->toDateTimeString());
    subscriptionEnding(User::factory()->create(), now()->addDay()->toDateTimeString());

    $this->artisan('subscriptions:expire-lapsed')
        ->expectsOutputToContain('2')
        ->assertSuccessful();
});
