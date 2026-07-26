<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Enums\VisitStatus;
use App\Events\Subscriptions\SubscriptionExpiring;
use App\Events\Visit\VisitNoShow;
use App\Models\Plan;
use App\Models\UserSubscription;
use App\Models\Visit;
use App\Services\Visit\VisitConfirmationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config()->set('visits.confirmation_grace_hours', 24);
});

// ── Audit finding MED-3 (#32) — unbounded scheduled scans ─────────
//
// Both scheduled jobs did `->get()` then `foreach`, pulling an entire growing
// table into memory. A backlog — the job paused, or a spike in bookings —
// makes peak memory unbounded. `processOverdue` additionally dispatched
// VisitNoShow *inside* its `lockForUpdate` transaction, so a slow listener
// held the visit row lock for its whole duration.
//
// Chunking is asserted through the SQL the scan issues rather than by
// measuring memory: a chunked read is a bounded window (LIMIT + an id cursor),
// an unbounded `get()` has neither. Creating enough rows to observe real
// memory movement would make the suite minutes slower and still be noisy.

/** @return list<string> the queries a callback issued */
function queriesIssuedBy(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $callback();

    $queries = array_map(
        fn (array $entry): string => $entry['query'],
        DB::getQueryLog(),
    );

    DB::disableQueryLog();

    return $queries;
}

it('scans overdue visits in bounded chunks rather than loading the table', function () {
    Visit::factory()->scheduled()->count(3)->create(['scheduled_at' => now()->subDays(2)]);

    $scan = collect(queriesIssuedBy(fn () => app(VisitConfirmationService::class)->processOverdue()))
        ->first(fn (string $query): bool => str_contains($query, 'from "visits"'));

    // A bounded window ordered by the id cursor — the shape chunkById emits,
    // and the shape an unbounded ->get() cannot have.
    expect($scan)->toContain('limit 200')
        ->and($scan)->toContain('order by "id" asc');
});

it('scans expiring subscriptions in bounded chunks rather than loading the table', function () {
    $plan = Plan::query()->firstOrFail();

    UserSubscription::factory()->count(3)->create([
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::ACTIVE,
        'ends_at' => now()->addDay(),
    ]);

    $scan = collect(queriesIssuedBy(fn () => $this->artisan('subscriptions:check-expiring')->run()))
        ->first(fn (string $query): bool => str_contains($query, 'from "user_subscriptions"'));

    expect($scan)->toContain('limit 200')
        ->and($scan)->toContain('order by "id" asc');
});

it('releases the visit row lock before the no-show notification is written', function () {
    // RefreshDatabase wraps each test in its own transaction, so the baseline
    // nesting level is 1, not 0. What matters is that the listener does not run
    // one level deeper — i.e. not inside penalize()'s lockForUpdate transaction.
    $baseline = DB::transactionLevel();
    $levelAtDispatch = null;

    Event::listen(VisitNoShow::class, function () use (&$levelAtDispatch): void {
        $levelAtDispatch = DB::transactionLevel();
    });

    Visit::factory()->scheduled()->create(['scheduled_at' => now()->subDays(2)]);

    app(VisitConfirmationService::class)->processOverdue();

    expect($levelAtDispatch)->toBe($baseline);
});

// ── Behaviour guards — chunking must not skip or double-process ───

it('processes every overdue visit across the scan', function () {
    Visit::factory()->scheduled()->count(5)->create(['scheduled_at' => now()->subDays(2)]);
    Visit::factory()->scheduled()->count(2)->create(['scheduled_at' => now()->addDays(2)]);

    $processed = app(VisitConfirmationService::class)->processOverdue();

    expect($processed)->toBe(5)
        ->and(Visit::query()->where('status', VisitStatus::EXPIRED)->count())->toBe(5)
        ->and(Visit::query()->where('status', VisitStatus::SCHEDULED)->count())->toBe(2);
});

it('dispatches one expiry event per subscription in the window', function () {
    $plan = Plan::query()->firstOrFail();

    UserSubscription::factory()->count(4)->create([
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::ACTIVE,
        'ends_at' => now()->addDay(),
    ]);

    // Outside the reminder window — must not be picked up.
    UserSubscription::factory()->create([
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::ACTIVE,
        'ends_at' => now()->addDays(30),
    ]);

    // Faked only now: Event::fake() replaces the dispatcher that Eloquent's
    // own creating/created hooks ride on, so faking before the factories run
    // would stop HasUuid populating `uuid` and the inserts would fail.
    Event::fake();

    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    Event::assertDispatchedTimes(SubscriptionExpiring::class, 4);
});
