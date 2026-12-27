<?php

declare(strict_types=1);

namespace App\Services\Retention;

use Illuminate\Support\Carbon;

class RetentionPeriods
{
    public function cutoff(string $period): Carbon
    {
        return now()->subDays((int) config("retention.days.{$period}"));
    }

    public function invalid(): array
    {
        return array_keys(array_filter(
            (array) config('retention.days'),
            fn (mixed $days): bool => ! is_int($days) || $days < 1,
        ));
    }
}
