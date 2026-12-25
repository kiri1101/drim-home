<?php

declare(strict_types=1);

return [
    'api_per_minute' => (int) env('API_RATE_LIMIT_PER_MINUTE', 60),
    'own_media_per_minute' => (int) env('OWN_MEDIA_RATE_LIMIT_PER_MINUTE', 300),
    'public_per_minute' => (int) env('PUBLIC_RATE_LIMIT_PER_MINUTE', 120),
    'per_ip_per_minute' => (int) env('API_RATE_LIMIT_PER_IP_PER_MINUTE', 1000),
    'sensitive_per_minute' => (int) env('SENSITIVE_RATE_LIMIT_PER_MINUTE', 5),
    'account_per_ip_per_minute' => (int) env('ACCOUNT_RATE_LIMIT_PER_IP_PER_MINUTE', 100),
    'emailed_link_per_minute' => (int) env('EMAILED_LINK_RATE_LIMIT_PER_MINUTE', 10),
    'social_per_minute' => (int) env('SOCIAL_RATE_LIMIT_PER_MINUTE', 10),
    'two_factor_per_minute' => (int) env('TWO_FACTOR_RATE_LIMIT_PER_MINUTE', 5),
    'two_factor_per_hour' => (int) env('TWO_FACTOR_RATE_LIMIT_PER_HOUR', 20),
];
