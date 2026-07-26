<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    /*
     * Audit SEC-15 (#27): bounded rather than ['*']. php-cors reflects the
     * requested verb back when this is a wildcard, so a wildcard advertises
     * methods the API never serves. This is every verb in routes/api.php.
     */
    'allowed_methods' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'],

    /*
     * Driven entirely by env so developer origins cannot ship to production —
     * they used to be hardcoded here. Comma-separated; falls back to
     * FRONTEND_URL, which production must set anyway (OAuth redirects and the
     * payment open-redirect defense both read it).
     *
     * `app:verify-production-safety` fails the deploy if a loopback origin or
     * a wildcard survives into this list.
     */
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', (string) env('FRONTEND_URL', 'http://localhost:3000'))),
    ))),

    'allowed_origins_patterns' => [],

    /*
     * Audit SEC-15 (#27): the set the SPA actually sends. Authorization carries
     * the Sanctum bearer token and application/json is not a CORS-safelisted
     * Content-Type, so both are required for any authenticated cross-origin
     * request. X-XSRF-TOKEN serves the stateful `sanctum/csrf-cookie` path.
     *
     * Adding a custom request header on the frontend means adding it here too,
     * otherwise the browser blocks the request at preflight.
     */
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With', 'X-XSRF-TOKEN'],

    'exposed_headers' => [],

    'max_age' => 86400,

    /*
     * Kept on: `sanctum/csrf-cookie` is in `paths`, so the stateful SPA path
     * needs it. Safe because `allowed_origins` is an explicit allow-list with
     * no patterns — the dangerous combination is credentials plus a reflected
     * arbitrary origin, which cannot occur here.
     */
    'supports_credentials' => true,

];
