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
*/

return [
    'api_per_minute' => (int) env('API_RATE_LIMIT_PER_MINUTE', 60),
    'public_per_minute' => (int) env('PUBLIC_RATE_LIMIT_PER_MINUTE', 120),
    'per_ip_per_minute' => (int) env('API_RATE_LIMIT_PER_IP_PER_MINUTE', 1000),
    'sensitive_per_minute' => (int) env('SENSITIVE_RATE_LIMIT_PER_MINUTE', 5),
];
