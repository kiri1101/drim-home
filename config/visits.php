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
];
