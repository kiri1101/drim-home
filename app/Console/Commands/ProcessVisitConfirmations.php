<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Visit\VisitConfirmationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('visits:process-confirmations')]
#[Description('Scan SCHEDULED visits past scheduled_at + visits.confirmation_grace_hours and apply no-show penalties + EXPIRED status transitions; expire PENDING requests whose time has passed, without penalty.')]
class ProcessVisitConfirmations extends Command
{
    public function handle(VisitConfirmationService $service): int
    {
        $processed = $service->processOverdue();
        $expired = $service->expireUnanswered();

        $this->info(sprintf('Processed %d overdue visit(s).', $processed));
        $this->info(sprintf('Expired %d unanswered request(s).', $expired));

        return self::SUCCESS;
    }
}
