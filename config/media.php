<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Image driver
    |--------------------------------------------------------------------------
    |
    | `gd` is the default because it is the only engine present everywhere this
    | code runs: it ships with PHP, it is in the CI extension list, and this
    | build has WebP *and* AVIF support. Imagick is not installed locally or in
    | CI, so defaulting to it would produce a pipeline that runs in neither.
    |
    | Switching to `imagick` (or a libvips driver later) is a config change, not
    | a rewrite — that is the whole point of going through Intervention.
    |
    */

    'driver' => env('MEDIA_IMAGE_DRIVER', 'gd'),

    /*
    |--------------------------------------------------------------------------
    | Disks
    |--------------------------------------------------------------------------
    |
    | Originals are archival: they are re-encoded from when the ladder changes,
    | and they are never served. They live on a private disk because a
    | full-resolution file has no reason to be reachable by URL (#114).
    |
    | Derivatives are the only thing the public ever sees. Pointing this at an
    | S3-compatible disk (Cloudflare R2) is a driver swap — see plan/media.md.
    |
    */

    'disks' => [
        'originals' => env('MEDIA_ORIGINALS_DISK', 'local'),
        'derivatives' => env('MEDIA_DERIVATIVES_DISK', 'public'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Derivative ladder
    |--------------------------------------------------------------------------
    |
    | Three widths, chosen against the feed rather than picked round numbers:
    | 400 covers a two-column phone tile at 2x, 800 covers a desktop feed column
    | at 2x, and 1600 covers the listing-detail hero. A fourth size would cost
    | storage and encode time for a breakpoint nothing requests.
    |
    | Images are only ever scaled *down*. Upscaling a small original produces a
    | larger file that looks worse, which is the opposite of the point.
    |
    */

    'widths' => [400, 800, 1600],

    /*
     * WebP first, JPEG as the fallback for anything that cannot take it.
     * AVIF is available in this GD build but deliberately not enabled yet: it
     * encodes far slower, and the saving over WebP does not pay for that on a
     * queue that has to keep up with bulk uploads.
     */
    'formats' => ['webp', 'jpg'],

    'quality' => [
        'webp' => 82,
        'jpg' => 82,
    ],

    /*
    |--------------------------------------------------------------------------
    | Decompression guard
    |--------------------------------------------------------------------------
    |
    | A JPEG that is small on disk can be enormous once decoded — a "pixel
    | bomb". GD allocates roughly 4 bytes per pixel, so 100 megapixels is about
    | 400MB of memory for one image, on a queue worker that may be running
    | several. Dimensions are checked before decoding and the file is rejected.
    |
    */

    'max_source_pixels' => (int) env('MEDIA_MAX_SOURCE_PIXELS', 50_000_000),

];
