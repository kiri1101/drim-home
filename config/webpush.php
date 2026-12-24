<?php

declare(strict_types=1);

return [

    'vapid' => [
        'subject' => env('VAPID_SUBJECT', 'mailto:support@drymhome.cm'),
        'public_key' => env('VAPID_PUBLIC_KEY', ''),
        'private_key' => env('VAPID_PRIVATE_KEY', ''),
    ],

    'ttl' => (int) env('WEBPUSH_TTL', 14400),

    'urgency' => env('WEBPUSH_URGENCY', 'normal'),

    'timeout' => (int) env('WEBPUSH_TIMEOUT', 10),

];
