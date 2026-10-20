<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Monitoring\QueryMonitor;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * Slow-query tracking (#229): forbids lazy loading, and feeds every query and
 * every command and job boundary to {@see QueryMonitor}.
 *
 * Its own provider rather than more of AppServiceProvider, which already
 * carries the rate limiters, the API docs and the boot-time assertions.
 */
class QueryMonitoringServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(QueryMonitor::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureLazyLoading();
        $this->trackOrigins();

        DB::listen(fn (QueryExecuted $query) => $this->monitor()->queryExecuted($query));
    }

    /**
     * A lazy load throws everywhere but production, so the suite fails on a
     * new N+1 before it ships. In production it is logged instead: a page that
     * runs a few extra queries is better than one that breaks.
     *
     * The handler is passed in every environment, null outside production.
     * It is static, so a handler set by an earlier boot (a test playing
     * production) would otherwise outlive the application that set it.
     */
    private function configureLazyLoading(): void
    {
        Model::preventLazyLoading();

        Model::handleLazyLoadingViolationUsing($this->app->isProduction()
            ? fn (Model $model, string $relation) => $this->monitor()->lazyLoaded($model, $relation)
            : null);
    }

    /**
     * Tells the monitor which command or job is running, so each entry names
     * its origin. The route needs no hook: the monitor asks the router.
     */
    private function trackOrigins(): void
    {
        Event::listen(CommandStarting::class, fn (CommandStarting $event) => $this->monitor()
            ->commandStarting((string) $event->command));

        Queue::before(fn (JobProcessing $event) => $this->monitor()->jobStarting($event->job->resolveName()));
        Queue::after(fn (JobProcessed $event) => $this->monitor()->jobFinished());

        // The Queue facade documents no hook for a job that throws; its event is listened to directly.
        Event::listen(JobExceptionOccurred::class, fn (JobExceptionOccurred $event) => $this->monitor()->jobFinished());
    }

    /**
     * Resolved per event, never captured at boot: the instance is scoped, and
     * a captured one would outlive the job or request it belongs to.
     */
    private function monitor(): QueryMonitor
    {
        return $this->app->make(QueryMonitor::class);
    }
}
