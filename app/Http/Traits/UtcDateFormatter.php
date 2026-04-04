<?php

namespace App\Http\Traits;

use App\Models\User;
use Carbon\Carbon;

trait UtcDateFormatter
{
    /**
     * Format a date to UTC timezone.
     *
     * @param User  $user
     * @param  string  $datetime
     * @return string
     */
    public function formatToUtc(User $user, string $datetime): string
    {
        return Carbon::parse($datetime, $user->profile->get('timezone'))
            ->utc();
    }

    /**
     * Format a date from UTC to user's timezone.
     *
     * @param User  $user
     * @param  string  $datetime
     * @return string
     */
    public function formatFromUtc(User $user, string $datetime): string
    {
        return Carbon::parse($datetime, 'UTC')
            ->setTimezone($user->profile->get('timezone'));
    }
}
