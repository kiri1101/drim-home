<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Enums\ReportStatus;
use App\Events\Reports\ReportResolved;
use App\Models\MarketActivity;
use App\Models\User;
use App\Notifications\ReportResolvedNotification;
use App\Services\Report\ReportService;

class SendReportResolvedNotification
{
    /**
     * The reporter always learns the outcome. The reported party is notified
     * only when the report is upheld — a dismissed report carries no signal to
     * the accused and surfacing it would just invite retaliation.
     */
    public function handle(ReportResolved $event): void
    {
        $report = $event->report;
        $outcome = $report->status;

        $report->reporter->notify(
            new ReportResolvedNotification($report, $outcome, 'reporter'),
        );

        if ($outcome === ReportStatus::UPHELD) {
            $target = $this->resolveTargetUser($event);

            $target?->notify(
                new ReportResolvedNotification($report, $outcome, 'target'),
            );
        }
    }

    /**
     * Map the polymorphic target to the user whose reputation absorbed the
     * penalty — mirrors {@see ReportService::resolveTargetUserId}.
     * Returns null when the target account/listing no longer resolves (the
     * penalty still landed by id; we just don't notify a missing account).
     */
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
