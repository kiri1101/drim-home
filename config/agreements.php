<?php

declare(strict_types=1);

return [
    'required' => (bool) env('AGREEMENTS_REQUIRED', false),

    'provisional_prefix' => 'provisoire',

    'versions' => [
        'terms' => (string) env('AGREEMENT_TERMS_VERSION', 'provisoire-1'),
        'privacy' => (string) env('AGREEMENT_PRIVACY_VERSION', 'provisoire-1'),
        'identity' => (string) env('AGREEMENT_IDENTITY_VERSION', 'provisoire-1'),
        'adult' => '18',
    ],
];
