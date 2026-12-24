<?php

namespace App\Http\Traits;

use App\Models\User;
use Carbon\Carbon;

trait UtcDateFormatter
{
    public function formatToUtc(User $user, string $datetime): string
    {
        return Carbon::parse($datetime, $user->profile->get('timezone'))
            ->utc();
    }

    public function formatFromUtc(User $user, string $datetime): string
    {
        return Carbon::parse($datetime, 'UTC')
            ->setTimezone($user->profile->get('timezone'));
    }
}
