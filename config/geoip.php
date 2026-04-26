<?php

declare(strict_types=1);

return [
    /*
     * MaxMind account credentials. The dev key is generated at
     * https://www.maxmind.com/en/accounts/.../license-key — one key per
     * environment, named `drim-home-{env}`. Required outside local/testing.
     */
    'account_id' => env('MAXMIND_ACCOUNT_ID'),
    'license_key' => env('MAXMIND_LICENSE_KEY'),

    /*
     * Edition of the GeoLite2 database. Country precision is sufficient for
     * CEMAC bloc geo-fencing — we don't need lat/lon or city-level data.
     */
    'edition_id' => env('MAXMIND_GEOIP_EDITION_ID', 'GeoLite2-Country'),

    /*
     * Path to the locally-stored .mmdb file. Lives in private storage so it's
     * never publicly accessible. Refreshed weekly via `php artisan geoip:update`.
     */
    'database_path' => env(
        'MAXMIND_GEOIP_DB_PATH',
        storage_path('app/private/geoip/GeoLite2-Country.mmdb'),
    ),

    /*
     * Permalink endpoint MaxMind exposes for license-key-authenticated
     * downloads. Fetched via HTTP Basic auth (account_id:license_key).
     */
    'download_url' => env('MAXMIND_DOWNLOAD_URL', 'https://download.maxmind.com/app/geoip_download'),
];
