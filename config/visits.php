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
];
