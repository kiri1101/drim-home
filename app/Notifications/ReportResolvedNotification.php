<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\ReportStatus;
use App\Models\Report;

class ReportResolvedNotification extends QueuedNotification
{
    public function __construct(
        private readonly Report $report,
        private readonly ReportStatus $outcome,
        private readonly string $audience,
    ) {}

    public function databaseType(object $notifiable): string
    {
        return 'report_resolved';
    }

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
