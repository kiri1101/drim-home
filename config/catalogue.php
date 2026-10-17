<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Public catalogue cache
|--------------------------------------------------------------------------
|
| How long the public catalogue stays in the cache (App\Services\Listing\
| CatalogueCache). Writes empty it at once through version keys, so a
| lifetime only bounds what nothing invalidates: an agent's name, avatar and
| trust score inside listing payloads (Phase C1, spec §2).
|
| Zero turns caching off, which helps when debugging.
|
*/

return [
    'cache' => [
        // The feed, the map, single listings and the location tree (its counts move with every listing).
        'ttl' => (int) env('CATALOGUE_CACHE_TTL', 60),

        // Property types and amenities.
        'reference_ttl' => (int) env('CATALOGUE_REFERENCE_CACHE_TTL', 3600),

        // Deeper feed pages are rare; leaving them out bounds how many entries one search can create.
        'max_page' => 5,
    ],
];
