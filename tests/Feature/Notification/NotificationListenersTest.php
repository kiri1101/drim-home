<?php

declare(strict_types=1);

use App\Enums\DisputeOutcome;
use App\Events\Grants\IdentityVerified;
use App\Events\Grants\ProfileCompleted;
use App\Events\Grants\ReviewSubmitted;
use App\Events\Reports\ReportResolved;
use App\Events\Subscriptions\SubscriptionExpiring;
use App\Events\Visit\DisputeResolved;
use App\Models\MarketActivity;
use App\Models\Plan;
use App\Models\Report;
use App\Models\User;
use App\Models\UserSubscription;
use App\Models\Visit;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('notifies the subscriber when their subscription is expiring', function () {
    // tier_rank 7 stays clear of the seeded plans (ranks 0–2), which share the
    // plans.(audience, tier_rank) unique index.
    $plan = Plan::factory()->forAgents(7)->create(['name' => 'Agent Pro']);
    $subscription = UserSubscription::factory()->create([
        'plan_id' => $plan->id,
        'ends_at' => now()->addDays(3),
    ]);

    event(new SubscriptionExpiring($subscription, 3));

    $notification = $subscription->user->notifications()->sole();
    expect($notification->type)->toBe('subscription_expiring')
        ->and($notification->data['plan_name'])->toBe('Agent Pro')
        ->and($notification->data['days_until_expiry'])->toBe(3)
        ->and($notification->data['subscription_id'])->toBe($subscription->uuid);
});

it('notifies both parties when a dispute is resolved, with side-specific audience', function () {
    $admin = User::factory()->create();
    $visit = Visit::factory()->disputed()->create();

    event(new DisputeResolved($visit, DisputeOutcome::UPHELD, $admin));

    $renterNotification = $visit->renter->notifications()->sole();
    $agentNotification = $visit->agent->notifications()->sole();

    expect($renterNotification->type)->toBe('dispute_resolved')
        ->and($renterNotification->data['audience'])->toBe('renter')
        ->and($renterNotification->data['outcome'])->toBe('upheld')
        ->and($renterNotification->data['visit_id'])->toBe($visit->uuid)
        ->and($agentNotification->data['audience'])->toBe('agent')
        ->and($agentNotification->data['outcome'])->toBe('upheld');
});

it('notifies both reporter and target when a report is upheld', function () {
    $admin = User::factory()->create();
    $reporter = User::factory()->create();
    $target = User::factory()->create();
    $report = Report::factory()->upheld()->forUser($target)->create([
        'reporter_id' => $reporter->id,
    ]);

    event(new ReportResolved($report, $admin));

    expect($reporter->notifications()->sole()->data['audience'])->toBe('reporter')
        ->and($target->notifications()->sole()->data['audience'])->toBe('target')
        ->and($target->notifications()->sole()->type)->toBe('report_resolved');
});

it('notifies the listing owner as the target when a listing report is upheld', function () {
    $admin = User::factory()->create();
    $reporter = User::factory()->create();
    $owner = User::factory()->create();
    $listing = MarketActivity::factory()->create(['user_id' => $owner->id]);
    $report = Report::factory()->upheld()->forListing($listing)->create([
        'reporter_id' => $reporter->id,
    ]);

    event(new ReportResolved($report, $admin));

    expect($owner->notifications()->sole()->data['audience'])->toBe('target');
});

it('notifies only the reporter when a report is dismissed', function () {
    $admin = User::factory()->create();
    $reporter = User::factory()->create();
    $target = User::factory()->create();
    $report = Report::factory()->dismissed()->forUser($target)->create([
        'reporter_id' => $reporter->id,
    ]);

    event(new ReportResolved($report, $admin));

    expect($reporter->notifications()->sole()->data['audience'])->toBe('reporter')
        ->and($target->notifications()->count())->toBe(0);
});

it('notifies the user when their identity is verified', function () {
    $user = User::factory()->create();

    event(new IdentityVerified($user));

    expect($user->notifications()->where('type', 'identity_verified')->count())->toBe(1);
});

it('notifies the user when their profile is completed', function () {
    $user = User::factory()->create();

    event(new ProfileCompleted($user));

    expect($user->notifications()->where('type', 'profile_completed')->count())->toBe(1);
});

it('notifies the reviewer only on the milestone review', function () {
    $user = User::factory()->create();

    event(new ReviewSubmitted($user, 5));

    $notification = $user->notifications()->where('type', 'review_milestone')->sole();
    expect($notification->data['review_count'])->toBe(5);
});

it('does not notify on a non-milestone review', function () {
    $user = User::factory()->create();

    event(new ReviewSubmitted($user, 3));

    expect($user->notifications()->where('type', 'review_milestone')->count())->toBe(0);
});
