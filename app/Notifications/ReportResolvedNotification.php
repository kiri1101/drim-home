<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\ReportStatus;
use App\Events\Reports\ReportResolved;
use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app outcome notice for a reviewed report. The reporter always receives one;
 * the reported user receives one only when the report is upheld. The `audience`
 * field ('reporter' | 'target') drives the copy.
 * Dispatched from a listener on {@see ReportResolved}.
 */
class ReportResolvedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Report $report,
        private readonly ReportStatus $outcome,
        private readonly string $audience,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'report_resolved';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'report_id' => $this->report->uuid,
            'outcome' => $this->outcome->value,
            'audience' => $this->audience,
            'reason' => $this->report->reason->value,
        ];
    }
}
