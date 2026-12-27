<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('RETENTION_ENABLED', false),

    'time' => env('RETENTION_TIME', '01:30'),

    'days' => [
        'identity_photos' => (int) env('RETENTION_IDENTITY_PHOTO_DAYS', 30),
        'deleted' => (int) env('RETENTION_DELETED_DAYS', 30),
        'visit_positions' => (int) env('RETENTION_VISIT_POSITION_DAYS', 90),
        'chat' => (int) env('RETENTION_CHAT_DAYS', 730),
        'notifications' => (int) env('RETENTION_NOTIFICATION_DAYS', 365),
        'identity_log_ips' => (int) env('RETENTION_IDENTITY_LOG_IP_DAYS', 365),
        'payments' => (int) env('RETENTION_PAYMENT_DAYS', 3653),
    ],
];
