<?php

declare(strict_types=1);

return [
    'enabled' => filter_var(env('RETENTION_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'time' => env('RETENTION_TIME', '01:30'),

    'days' => [
        'identity_photos' => filter_var(env('RETENTION_IDENTITY_PHOTO_DAYS', 30), FILTER_VALIDATE_INT),
        'deleted' => filter_var(env('RETENTION_DELETED_DAYS', 30), FILTER_VALIDATE_INT),
        'visit_positions' => filter_var(env('RETENTION_VISIT_POSITION_DAYS', 90), FILTER_VALIDATE_INT),
        'chat' => filter_var(env('RETENTION_CHAT_DAYS', 730), FILTER_VALIDATE_INT),
        'notifications' => filter_var(env('RETENTION_NOTIFICATION_DAYS', 365), FILTER_VALIDATE_INT),
        'identity_log_ips' => filter_var(env('RETENTION_IDENTITY_LOG_IP_DAYS', 365), FILTER_VALIDATE_INT),
        'payments' => filter_var(env('RETENTION_PAYMENT_DAYS', 3653), FILTER_VALIDATE_INT),
    ],
];
