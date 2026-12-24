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

class QueryMonitoringServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(QueryMonitor::class);
    }

    public function boot(): void
    {
        $this->configureLazyLoading();
        $this->trackOrigins();

        DB::listen(fn (QueryExecuted $query) => $this->monitor()->queryExecuted($query));
    }

    private function configureLazyLoading(): void
    {
        Model::preventLazyLoading();

        Model::handleLazyLoadingViolationUsing($this->app->isProduction()
            ? fn (Model $model, string $relation) => $this->monitor()->lazyLoaded($model, $relation)
            : null);
    }

    private function trackOrigins(): void
    {
        Event::listen(CommandStarting::class, fn (CommandStarting $event) => $this->monitor()
            ->commandStarting((string) $event->command));

        Queue::before(fn (JobProcessing $event) => $this->monitor()->jobStarting($event->job->resolveName()));
        Queue::after(fn (JobProcessed $event) => $this->monitor()->jobFinished());

        Event::listen(JobExceptionOccurred::class, fn (JobExceptionOccurred $event) => $this->monitor()->jobFinished());
    }

    private function monitor(): QueryMonitor
    {
        return $this->app->make(QueryMonitor::class);
    }
}
