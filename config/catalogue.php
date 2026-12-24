<?php

declare(strict_types=1);

return [
    'cache' => [
        'ttl' => (int) env('CATALOGUE_CACHE_TTL', 60),

        'reference_ttl' => (int) env('CATALOGUE_REFERENCE_CACHE_TTL', 3600),

        'max_page' => 5,
    ],
];
