<?php

declare(strict_types=1);

namespace App\Events\Reports;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when an admin closes out a report. Phase 10 (Notifications) will
 * register the listener — for now this is a recorded event without an
 * externalised side effect.
 */
class ReportResolved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Report $report,
        public readonly User $admin,
    ) {}
}
