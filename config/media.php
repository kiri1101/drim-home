<?php

declare(strict_types=1);

return [

    'driver' => env('MEDIA_IMAGE_DRIVER', 'gd'),

    'disks' => [
        'uploads' => env('MEDIA_UPLOADS_DISK', 'local'),
        'originals' => env('MEDIA_ORIGINALS_DISK', 'local'),
        'derivatives' => env('MEDIA_DERIVATIVES_DISK', 'public'),
    ],

    'jobs' => [
        'tries' => (int) env('MEDIA_JOB_TRIES', 15),
        'process_backoff' => [10, 60],
        'settle_backoff' => [10, 60, 300, 900],
        'delete_backoff' => [60, 600, 3600, 21600, 43200],
        'lock_seconds' => (int) env('MEDIA_JOB_LOCK_SECONDS', 120),
        'lock_wait_seconds' => (int) env('MEDIA_JOB_LOCK_WAIT_SECONDS', 30),
        'stale_after_minutes' => (int) env('MEDIA_JOB_STALE_AFTER_MINUTES', 30),
    ],

    'widths' => [400, 800, 1600],

    'formats' => ['webp', 'jpg'],

    'quality' => [
        'webp' => 82,
        'jpg' => 82,
    ],

    'max_source_pixels' => (int) env('MEDIA_MAX_SOURCE_PIXELS', 50_000_000),

    'min_photos_to_publish' => (int) env('MEDIA_MIN_PHOTOS_TO_PUBLISH', 3),

    'gates' => [

        'enabled' => (bool) env('MEDIA_GATES_ENABLED', true),

        'min_long_edge' => (int) env('MEDIA_GATE_MIN_LONG_EDGE', 800),

        'min_sharpness' => (float) env('MEDIA_GATE_MIN_SHARPNESS', 12.0),

        'duplicate_distance' => (int) env('MEDIA_GATE_DUPLICATE_DISTANCE', 6),
    ],

];
