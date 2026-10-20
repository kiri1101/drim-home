<?php

declare(strict_types=1);

use App\Models\User;
use App\Providers\QueryMonitoringServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;

// Console events reach the event bus only when a test asks; outside tests they
// always do, and the command a query came from is read from them.
uses(RefreshDatabase::class, WithConsoleEvents::class);

// ── Slow-query tracking (#229) ────────────────────────────────────
//
// Slow queries are made slow for real, with pg_sleep, rather than by firing a
// QueryExecuted event with an invented duration: the listener under test is
// the one the framework calls, timed the way the framework times it.

beforeEach(function (): void {
    // The seeding in tests/Pest.php ran inside this test's unit of work. A
    // fresh monitor starts the budget from zero, as each request and job does.
    app()->forgetScopedInstances();

    config()->set('monitoring.slow_query_ms', 1000);
    config()->set('monitoring.query_budget_ms', 10_000);
});

/** Routes the slow-queries channel to a handler the test can read. */
function slowQueryLog(): TestHandler
{
    config()->set('logging.channels.slow-queries', ['driver' => 'monolog', 'handler' => TestHandler::class]);
    Log::forgetChannel('slow-queries');

    return Log::channel('slow-queries')->getLogger()->getHandlers()[0];
}

/**
 * @return list<array<string, mixed>> the context of every entry with this message
 */
function slowQueryEntries(TestHandler $log, string $message): array
{
    return array_values(array_map(
        fn (LogRecord $record): array => $record->context,
        array_filter($log->getRecords(), fn (LogRecord $record): bool => $record->message === $message),
    ));
}

/** A job whose only work is a number of 30 ms queries. */
final class SleepingQueriesJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $queries) {}

    public function handle(): void
    {
        foreach (range(1, $this->queries) as $query) {
            DB::select('select pg_sleep(0.03)');
        }
    }

    public function displayName(): string
    {
        return "sleeping-queries x{$this->queries}";
    }
}

// ── Lazy loading ──────────────────────────────────────────────────

it('forbids lazy loading outside production', function () {
    User::factory()->count(2)->create();

    expect(fn () => User::query()->get()->each(fn (User $user) => $user->profile))
        ->toThrow(LazyLoadingViolationException::class);
});

it('logs a lazy load in production once per relation, instead of throwing', function () {
    $log = slowQueryLog();
    User::factory()->count(3)->create();

    app()->detectEnvironment(fn (): string => 'production');
    app()->register(QueryMonitoringServiceProvider::class, force: true);

    $users = User::query()->get();
    $users->each(fn (User $user) => $user->profile);

    expect(slowQueryEntries($log, 'Lazy loading'))->toBe([
        ['model' => User::class, 'relation' => 'profile', 'origin' => 'unknown'],
    ])->and($users->every(fn (User $user): bool => $user->relationLoaded('profile')))->toBeTrue();
});

it('resets the lazy-loading handler on every boot, so production logging never leaks into a later test', function () {
    Model::handleLazyLoadingViolationUsing(fn () => null);

    app()->register(QueryMonitoringServiceProvider::class, force: true);
    User::factory()->count(2)->create();

    expect(fn () => User::query()->get()->each(fn (User $user) => $user->profile))
        ->toThrow(LazyLoadingViolationException::class);
});

// ── One slow query ────────────────────────────────────────────────

it('logs a query slower than the threshold, without its bindings', function () {
    $log = slowQueryLog();
    config()->set('monitoring.slow_query_ms', 50);

    DB::select('select pg_sleep(0.06), ? as email', ['someone@example.com']);

    $entries = slowQueryEntries($log, 'Slow query');

    expect($entries)->toHaveCount(1)
        ->and($entries[0]['sql'])->toBe('select pg_sleep(0.06), ? as email')
        ->and($entries[0]['ms'])->toBeGreaterThanOrEqual(60)
        ->and($entries[0]['connection'])->toBe('pgsql')
        ->and(json_encode($log->getRecords()))->not->toContain('someone@example.com');
});

it('stays quiet about a query under the threshold', function () {
    $log = slowQueryLog();
    config()->set('monitoring.slow_query_ms', 1000);

    DB::select('select pg_sleep(0.06)');

    expect($log->getRecords())->toBe([]);
});

it('names the route that issued a slow query by its template, not its path', function () {
    $log = slowQueryLog();
    config()->set('monitoring.slow_query_ms', 50);
    Route::get('/monitor-probe/{id}', fn () => DB::select('select pg_sleep(0.06)'));

    $this->getJson('/monitor-probe/42')->assertOk();

    expect(slowQueryEntries($log, 'Slow query')[0]['origin'])->toBe('GET monitor-probe/{id}');
});

it('names the command that issued a slow query', function () {
    $log = slowQueryLog();
    config()->set('monitoring.slow_query_ms', 50);
    Artisan::registerCommand(new ClosureCommand('monitor:probe', function (): int {
        DB::select('select pg_sleep(0.06)');

        return Command::SUCCESS;
    }));

    $this->artisan('monitor:probe')->assertSuccessful();

    expect(slowQueryEntries($log, 'Slow query')[0]['origin'])->toBe('command monitor:probe');
});

it('names the queued job that issued a slow query, then hands the origin back', function () {
    $log = slowQueryLog();
    config()->set('monitoring.slow_query_ms', 25);
    Route::get('/monitor-probe', function () {
        SleepingQueriesJob::dispatchSync(1);

        return DB::select('select pg_sleep(0.03)');
    });

    $this->getJson('/monitor-probe')->assertOk();

    expect(array_column(slowQueryEntries($log, 'Slow query'), 'origin'))->toBe([
        'job sleeping-queries x1',
        'GET monitor-probe',
    ]);
});

// ── A unit of work's total ────────────────────────────────────────

it('reports a unit of work whose queries add up past the budget, once', function () {
    $log = slowQueryLog();
    config()->set('monitoring.query_budget_ms', 50);

    foreach (range(1, 4) as $query) {
        DB::select('select pg_sleep(0.03)');
    }

    $entries = slowQueryEntries($log, 'Query budget exceeded');

    expect($entries)->toHaveCount(1)
        ->and($entries[0]['queries'])->toBe(2)
        ->and($entries[0]['ms'])->toBeGreaterThan(50)
        ->and($entries[0]['budget_ms'])->toBe(50)
        ->and(slowQueryEntries($log, 'Slow query'))->toBe([]);
});

it('gives each queued job a budget of its own', function () {
    $log = slowQueryLog();
    config()->set('monitoring.query_budget_ms', 50);

    // Two jobs under the budget, then one over it. Were the total carried from
    // job to job, the second job would be blamed for the first one's time.
    dispatch(new SleepingQueriesJob(1))->onConnection('database');
    dispatch(new SleepingQueriesJob(1))->onConnection('database');
    dispatch(new SleepingQueriesJob(2))->onConnection('database');

    // The worker shares the suite's process, which is past the 128 MB default
    // long before this test runs: the worker would stop after one job (exit 12).
    $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 4096])->assertSuccessful();

    expect(array_column(slowQueryEntries($log, 'Query budget exceeded'), 'origin'))
        ->toBe(['job sleeping-queries x2']);
});
