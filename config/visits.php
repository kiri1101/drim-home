<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Visit Fee
    |--------------------------------------------------------------------------
    | Platform-wide flat fee charged to the renter when booking a visit.
    | Held in escrow until the visit completes (both parties confirm, or
    | silence-is-consent rules fire).
    */
    'fee' => (float) env('VISIT_FEE', 3000),

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    */
    'currency' => env('VISIT_CURRENCY', 'XAF'),

    /*
    |--------------------------------------------------------------------------
    | Maximum booking window
    |--------------------------------------------------------------------------
    | Renters cannot schedule a visit further than this many days in the
    | future (prevents indefinite escrow locks).
    */
    'max_schedule_days' => (int) env('VISIT_MAX_SCHEDULE_DAYS', 90),

    /*
    |--------------------------------------------------------------------------
    | Escrow deadline
    |--------------------------------------------------------------------------
    | Hours after scheduled_at before escrow auto-resolves via
    | silence-is-consent rules.
    */
    'escrow_deadline_hours' => (int) env('VISIT_ESCROW_DEADLINE_HOURS', 48),
];
