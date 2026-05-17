<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Visit\VisitConfirmationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('visits:process-confirmations')]
#[Description('Scan SCHEDULED visits past scheduled_at + visits.confirmation_grace_hours and apply no-show penalties + EXPIRED status transitions.')]
class ProcessVisitConfirmations extends Command
{
    public function handle(VisitConfirmationService $service): int
    {
        $processed = $service->processOverdue();

        $this->info(sprintf('Processed %d overdue visit(s).', $processed));

        return self::SUCCESS;
    }
}
