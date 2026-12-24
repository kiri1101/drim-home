<?php

declare(strict_types=1);

return [
    'account_id' => env('MAXMIND_ACCOUNT_ID'),
    'license_key' => env('MAXMIND_LICENSE_KEY'),

    'edition_id' => env('MAXMIND_GEOIP_EDITION_ID', 'GeoLite2-Country'),

    'database_path' => env(
        'MAXMIND_GEOIP_DB_PATH',
        storage_path('app/private/geoip/GeoLite2-Country.mmdb'),
    ),

    'download_url' => env('MAXMIND_DOWNLOAD_URL', 'https://download.maxmind.com/app/geoip_download'),
];
