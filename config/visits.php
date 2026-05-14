<?php

declare(strict_types=1);

return [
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

    /*
    |--------------------------------------------------------------------------
    | Payment timeout for gateway-funded bookings
    |--------------------------------------------------------------------------
    | Minutes a visit can stay in `awaiting_payment` before the cleanup
    | job cancels it and frees the listing slot. Should track the gateway
    | session lifetime — CinetPay sessions hover around 30 min.
    */
    'payment_timeout_minutes' => (int) env('VISIT_PAYMENT_TIMEOUT_MINUTES', 30),
];
