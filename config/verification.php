<?php

return [
    'max_attempts' => (int) env('VERIFICATION_MAX_ATTEMPTS', 3),
    'cooldown_hours' => (int) env('VERIFICATION_COOLDOWN_HOURS', 24),
    'disk' => env('VERIFICATION_DISK', 'local'),
    'path_prefix' => 'verifications',

    /*
     * Server-side pepper for HMAC-SHA256 of document numbers. A DB leak alone
     * is useless without env access. Never rotate without a rehash plan — the
     * hash is deterministic, so changing the pepper invalidates every existing
     * row's duplicate-detection lookup.
     */
    'hash_pepper' => env('VERIFICATION_HASH_PEPPER'),
];
