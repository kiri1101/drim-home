<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Maximum booking window
    |--------------------------------------------------------------------------
    | Renters cannot schedule a visit further than this many days in the
    | future.
    */
    'max_schedule_days' => (int) env('VISIT_MAX_SCHEDULE_DAYS', 90),

    /*
    |--------------------------------------------------------------------------
    | Concurrent pending visits per renter
    |--------------------------------------------------------------------------
    | Cap on how many visits a single renter can have in PENDING or SCHEDULED
    | state at once. Replaces escrow's economic friction now that the platform
    | no longer holds funds. Trying to book past this returns 429
    | TOO_MANY_PENDING_VISITS.
    */
    'max_concurrent_pending' => (int) env('VISIT_MAX_CONCURRENT_PENDING', 3),

    /*
    |--------------------------------------------------------------------------
    | No-show grace window
    |--------------------------------------------------------------------------
    | Hours past `scheduled_at` that a SCHEDULED visit can sit unresolved
    | before the platform treats it as a no-show. The scheduled command
    | `visits:process-confirmations` scans for such visits and (a) increments
    | `trust_scores.no_show_count` on whichever party did not confirm, then
    | (b) transitions the visit to EXPIRED. Tunable per environment if
    | launch metrics show users need more leeway.
    */
    'confirmation_grace_hours' => (int) env('VISIT_CONFIRMATION_GRACE_HOURS', 24),
];
