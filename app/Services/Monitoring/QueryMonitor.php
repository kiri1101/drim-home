<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * Writes the slow-queries log (#229). It records three things: a single query
 * slower than `monitoring.slow_query_ms`, a unit of work whose queries add up
 * past `monitoring.query_budget_ms`, and, in production only, a lazy load that
 * everywhere else would have thrown.
 *
 * Bound scoped, so each unit of work gets its own instance. The queue worker
 * forgets scoped instances before every job and Octane before every request,
 * and PHP-FPM builds a fresh application per request anyway. A budget, an
 * origin or a reported lazy load therefore never carries into the next unit.
 *
 * Bindings are never written: they carry emails, phone numbers and document
 * hashes. The SQL, with its placeholders, is what identifies a query anyway.
 */
final class QueryMonitor
{
    public const string CHANNEL = 'slow-queries';

    private ?string $command = null;

    /**
     * Names of the jobs running in this unit, innermost last. A stack because
     * a job dispatched synchronously runs inside the request or job that
     * dispatched it, and the origin must go back to that one when it ends.
     *
     * @var list<string>
     */
    private array $jobs = [];

    private int $queries = 0;

    private float $milliseconds = 0.0;

    private bool $budgetReported = false;

    /** @var array<string, true> keyed "Model.relation" */
    private array $lazyLoadsReported = [];

    public function commandStarting(string $command): void
    {
        $this->command = $command;
    }

    public function jobStarting(string $job): void
    {
        $this->jobs[] = $job;
    }

    public function jobFinished(): void
    {
        array_pop($this->jobs);
    }

    /**
     * Counts the query toward this unit's budget, and logs it if it alone was
     * slow. The budget is reported once, on the query that crosses it, with
     * the count so far: many quick queries point at an N+1, a few long ones
     * at a missing index.
     */
    public function queryExecuted(QueryExecuted $query): void
    {
        $this->queries++;
        $this->milliseconds += $query->time;

        if ($query->time > (int) config('monitoring.slow_query_ms')) {
            $this->log('Slow query', [
                'ms' => $query->time,
                'sql' => $query->sql,
                'connection' => $query->connectionName,
                'origin' => $this->origin(),
            ]);
        }

        $budget = (int) config('monitoring.query_budget_ms');

        if (! $this->budgetReported && $this->milliseconds > $budget) {
            $this->budgetReported = true;

            $this->log('Query budget exceeded', [
                'ms' => round($this->milliseconds, 2),
                'queries' => $this->queries,
                'budget_ms' => $budget,
                'origin' => $this->origin(),
            ]);
        }
    }

    /**
     * Logs a lazy load once per model and relation. Eloquent reports every
     * model in the collection, so a loop over 200 rows would otherwise write
     * 200 identical entries.
     */
    public function lazyLoaded(Model $model, string $relation): void
    {
        $key = $model::class.'.'.$relation;

        if (isset($this->lazyLoadsReported[$key])) {
            return;
        }

        $this->lazyLoadsReported[$key] = true;

        $this->log('Lazy loading', [
            'model' => $model::class,
            'relation' => $relation,
            'origin' => $this->origin(),
        ]);
    }

    /**
     * What issued the query: the innermost job, else the route, else the
     * command. A job comes first because the worker running it is itself a
     * command, `queue:work`, which says nothing about the query.
     *
     * A route is named by its template, "GET api/v1/listings/{listing}", so
     * one slow endpoint reads as one origin however many ids it is called with.
     */
    private function origin(): string
    {
        $job = end($this->jobs);
        $route = Route::current();

        return match (true) {
            $job !== false => "job {$job}",
            $route !== null => request()->method().' '.$route->uri(),
            $this->command !== null => "command {$this->command}",
            default => 'unknown',
        };
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(string $message, array $context): void
    {
        Log::channel(self::CHANNEL)->warning($message, $context);
    }
}
