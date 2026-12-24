<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Enums\ReportStatus;
use App\Events\Reports\ReportResolved;
use App\Models\MarketActivity;
use App\Models\User;
use App\Notifications\ReportResolvedNotification;
use App\Services\Notification\NotificationDispatcher;

class SendReportResolvedNotification
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function handle(ReportResolved $event): void
    {
        $report = $event->report;
        $outcome = $report->status;

        $this->dispatcher->send(
            $report->reporter,
            new ReportResolvedNotification($report, $outcome, 'reporter'),
        );

        if ($outcome === ReportStatus::UPHELD) {
            $target = $this->resolveTargetUser($event);

            if ($target !== null) {
                $this->dispatcher->send(
                    $target,
                    new ReportResolvedNotification($report, $outcome, 'target'),
                );
            }
        }
    }

    private function resolveTargetUser(ReportResolved $event): ?User
    {
        $report = $event->report;

        return match ($report->reportable_type) {
            User::class => User::query()->whereKey($report->reportable_id)->first(),
            MarketActivity::class => MarketActivity::query()
                ->whereKey($report->reportable_id)
                ->first()?->user,
            default => null,
        };
    }
}
