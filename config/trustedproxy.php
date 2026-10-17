<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Trusted proxies
|--------------------------------------------------------------------------
|
| The addresses allowed to tell Laravel who the visitor is, through
| X-Forwarded-For and X-Device-Id: the Nuxt server, and any reverse proxy in
| front of Laravel. Comma-separated. Laravel's TrustProxies middleware reads
| this key at request time.
|
| Never "*": the API stays publicly reachable for payment webhooks, social
| callbacks and the admin app, and trusting every caller would let anyone pick
| the IP the rate limits and the guest country fence key on (Phase C1).
|
*/

return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
