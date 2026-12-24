<?php

declare(strict_types=1);

return [

    'default' => env('PAYMENT_PROVIDER', 'cinetpay'),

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

            'mode' => env('PAYUNIT_MODE', 'test'),

            'api_user' => env('PAYUNIT_API_USER', ''),
            'api_password' => env('PAYUNIT_API_PASSWORD', ''),
            'application_token' => env('PAYUNIT_APPLICATION_TOKEN', ''),
        ],

    ],

];
