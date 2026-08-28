<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Active provider
    |--------------------------------------------------------------------------
    |
    | Which driver handles a charge when the routing layer does not name one.
    |
    | Routing already exists and predates this: `payment_gateways`, the
    | `country_currency_gateway` pivot and PaymentGatewayResolver pick a gateway
    | per (country, currency). This value is the fallback for when that lookup
    | yields a code with no driver behind it, and the switch for moving the whole
    | platform between providers without touching the pivot.
    |
    */

    'default' => env('PAYMENT_PROVIDER', 'cinetpay'),

    /*
     * Fail fast. Every call here happens either inside a user's request (the
     * checkout redirect) or inside a queued webhook reconciliation, and a
     * provider having a bad day should not hold either open.
     */
    'timeout' => (int) env('PAYMENT_TIMEOUT', 20),

    'providers' => [

        'cinetpay' => [
            'api_key' => env('CINETPAY_API_KEY', ''),
            'site_id' => env('CINETPAY_SITE_ID', ''),
            'secret_key' => env('CINETPAY_SECRET_KEY', ''),
            'base_url' => env('CINETPAY_BASE_URL', 'https://api-checkout.cinetpay.com/v2'),
        ],

        'payunit' => [
            'base_url' => env('PAYUNIT_BASE_URL', 'https://gateway.payunit.net'),

            /*
             * `test` or `live`. The application token differs between the two, so
             * changing one without the other produces auth failures that look
             * exactly like bad credentials.
             */
            'mode' => env('PAYUNIT_MODE', 'test'),

            'api_user' => env('PAYUNIT_API_USER', ''),
            'api_password' => env('PAYUNIT_API_PASSWORD', ''),
            'application_token' => env('PAYUNIT_APPLICATION_TOKEN', ''),
        ],

    ],

];
