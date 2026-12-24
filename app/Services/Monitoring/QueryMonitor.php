<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

final class QueryMonitor
{
    public const string CHANNEL = 'slow-queries';

    private ?string $command = null;

    private array $jobs = [];

    private int $queries = 0;

    private float $milliseconds = 0.0;

    private bool $budgetReported = false;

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

    private function log(string $message, array $context): void
    {
        Log::channel(self::CHANNEL)->warning($message, $context);
    }
}
