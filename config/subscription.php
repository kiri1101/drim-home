<?php

declare(strict_types=1);

return [
    'grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 7),

    'reminder_days' => env('SUBSCRIPTION_REMINDER_DAYS', '14,7,3,1'),

    'end_notice_days' => (int) env('SUBSCRIPTION_END_NOTICE_DAYS', 30),

    'sweep_time' => env('SUBSCRIPTION_SWEEP_TIME', '04:00'),

    'reminder_time' => env('SUBSCRIPTION_REMINDER_TIME', '09:00'),

    'promotion_max_days' => (int) env('SUBSCRIPTION_PROMOTION_MAX_DAYS', 731),

    'promotion_batch' => (int) env('SUBSCRIPTION_PROMOTION_BATCH', 200),

    'timezone' => env('SUBSCRIPTION_TIMEZONE', 'Africa/Douala'),
];
