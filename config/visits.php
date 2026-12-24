<?php

declare(strict_types=1);

return [
    'max_schedule_days' => (int) env('VISIT_MAX_SCHEDULE_DAYS', 90),

    'max_concurrent_pending' => (int) env('VISIT_MAX_CONCURRENT_PENDING', 3),

    'confirmation_grace_hours' => (int) env('VISIT_CONFIRMATION_GRACE_HOURS', 24),
];
