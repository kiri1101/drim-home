<?php

return [
    'max_attempts' => (int) env('VERIFICATION_MAX_ATTEMPTS', 3),
    'cooldown_hours' => (int) env('VERIFICATION_COOLDOWN_HOURS', 24),
    'disk' => env('VERIFICATION_DISK', 'local'),
    'path_prefix' => 'verifications',

    'hash_pepper' => env('VERIFICATION_HASH_PEPPER'),
];
