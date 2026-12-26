<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\PlanEndKind;
use Carbon\CarbonImmutable;

final readonly class PlanCoverage
{
    public function __construct(
        public PlanEndKind $kind,
        public string $name,
        public CarbonImmutable $endsAt,
        private int $graceDays,
        private string $sweepTime,
        private string $timezone,
        public ?int $campaignId = null,
    ) {}

    public function hasEnded(): bool
    {
        return $this->endsAt->isPast();
    }

    public function lastDay(): CarbonImmutable
    {
        return $this->endsAt->subSecond()->setTimezone($this->timezone)->startOfDay();
    }

    public function comesDownOn(): CarbonImmutable
    {
        return $this->comesDownAt()->setTimezone($this->timezone)->startOfDay();
    }

    public function comesDownAt(): CarbonImmutable
    {
        $lapse = $this->endsAt->utc()->addDays($this->graceDays);
        $sweep = $lapse->setTimeFromTimeString($this->sweepTime);

        return $sweep->lessThan($lapse) ? $sweep->addDay() : $sweep;
    }

    public function onlineUntil(): CarbonImmutable
    {
        return $this->comesDownOn()->subDay();
    }

    public function daysLeft(): int
    {
        return (int) round(CarbonImmutable::now($this->timezone)->startOfDay()->diffInDays($this->comesDownOn()));
    }
}
