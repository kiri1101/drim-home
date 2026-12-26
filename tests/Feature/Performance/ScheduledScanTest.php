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
    $baseline = DB::transactionLevel();
    $levelAtDispatch = null;

    Event::listen(VisitNoShow::class, function () use (&$levelAtDispatch): void {
        $levelAtDispatch = DB::transactionLevel();
    });

    Visit::factory()->scheduled()->create(['scheduled_at' => now()->subDays(2)]);

    app(VisitConfirmationService::class)->processOverdue();

    expect($levelAtDispatch)->toBe($baseline);
});

it('processes every overdue visit across the scan', function () {
    Visit::factory()->scheduled()->count(5)->create(['scheduled_at' => now()->subDays(2)]);
    Visit::factory()->scheduled()->count(2)->create(['scheduled_at' => now()->addDays(2)]);

    $processed = app(VisitConfirmationService::class)->processOverdue();

    expect($processed)->toBe(5)
        ->and(Visit::query()->where('status', VisitStatus::EXPIRED)->count())->toBe(5)
        ->and(Visit::query()->where('status', VisitStatus::SCHEDULED)->count())->toBe(2);
});

it('dispatches one expiry event per subscription in the window', function () {
    $plan = Plan::query()->where('slug', 'renter-explorer')->firstOrFail();

    UserSubscription::factory()->count(4)->create([
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::ACTIVE,
        'ends_at' => now()->addDay(),
    ]);

    UserSubscription::factory()->create([
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::ACTIVE,
        'ends_at' => now()->addDays(30),
    ]);

    Event::fake();

    $this->artisan('subscriptions:check-expiring')->assertSuccessful();

    Event::assertDispatchedTimes(SubscriptionExpiring::class, 4);
});
