<?php

declare(strict_types=1);

namespace App\Services\Retention;

use Illuminate\Support\Carbon;
use LogicException;

class RetentionPeriods
{
    private const array REQUIRED = [
        'identity_photos',
        'deleted',
        'visit_positions',
        'chat',
        'notifications',
        'identity_log_ips',
        'payments',
    ];

    public function cutoff(string $period): Carbon
    {
        if (! $this->isValid($period)) {
            throw new LogicException("The retention period {$period} must be a whole number of days, at least one.");
        }

        return now()->subDays(config("retention.days.{$period}"));
    }

    public function invalid(): array
    {
        return array_values(array_filter(self::REQUIRED, fn (string $period): bool => ! $this->isValid($period)));
    }

    private function isValid(string $period): bool
    {
        $days = config("retention.days.{$period}");

        return is_int($days) && $days >= 1;
    }
}
