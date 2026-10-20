<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Rate limits
|--------------------------------------------------------------------------
|
| Requests per minute for the named limiters in AppServiceProvider. Guests
| are counted per device (the X-Device-Id the Nuxt server sends), signed-in
| users per account, and every request also per IP, against
| `per_ip_per_minute`.
|
| `public` is higher than `api` because one search page fans out into its
| feed, its map and up to eight counts. The IP ceiling is a starting value:
| how many people share one address on MTN or Orange data in Douala is
| unknown until real traffic says so. CI raises every value, because all of
| its browser tests come from one machine.
|
| `account_per_ip_per_minute` is the ceiling over sign-in, sign-up and
| password recovery (#224). Those count per device below it, so strangers on
| one mobile address don't use up each other's budget; the ceiling stops a
| client that drops cookies. Their per-email and per-device budgets are fixed
| in AppServiceProvider.
|
*/

return [
    'api_per_minute' => (int) env('API_RATE_LIMIT_PER_MINUTE', 60),
    'public_per_minute' => (int) env('PUBLIC_RATE_LIMIT_PER_MINUTE', 120),
    'per_ip_per_minute' => (int) env('API_RATE_LIMIT_PER_IP_PER_MINUTE', 1000),
    'sensitive_per_minute' => (int) env('SENSITIVE_RATE_LIMIT_PER_MINUTE', 5),
    'account_per_ip_per_minute' => (int) env('ACCOUNT_RATE_LIMIT_PER_IP_PER_MINUTE', 100),
];
