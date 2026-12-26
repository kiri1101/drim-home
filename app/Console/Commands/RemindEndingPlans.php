<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Subscription\PlanEndReminderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('plans:remind-ending')]
#[Description('Email the agents whose promotion, offer or subscription is about to end.')]
class RemindEndingPlans extends Command
{
    public function handle(PlanEndReminderService $reminders): int
    {
        $this->info(sprintf('Sent %d reminder(s).', $reminders->remindAll()));

        return self::SUCCESS;
    }
}
