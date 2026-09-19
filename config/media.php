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

    /*
    |--------------------------------------------------------------------------
    | Minimum photos to publish (#131, decision D5)
    |--------------------------------------------------------------------------
    |
    | In the weighted feed a listing with no photos is an empty tile, and a
    | rental decision needs more than one room. Counts every image on the
    | listing and its property, processed or not; video doesn't count.
    |
    | A product rule, not a quality one, so `gates.enabled` below does not turn
    | it off. Admin-tunable at runtime as a platform setting under this key.
    |
    */

    'min_photos_to_publish' => (int) env('MEDIA_MIN_PHOTOS_TO_PUBLISH', 3),

    /*
    |--------------------------------------------------------------------------
    | Publish gates
    |--------------------------------------------------------------------------
    |
    | Quality checks enforced when a listing is published, judged on signals the
    | pipeline computed earlier. All deterministic — no model, no API.
    |
    */

    'gates' => [

        'enabled' => (bool) env('MEDIA_GATES_ENABLED', true),

        /*
         * Long edge in pixels. 800 matches the middle ladder rung: below it, the
         * feed is serving an upscale, which looks worse than serving nothing.
         */
        'min_long_edge' => (int) env('MEDIA_GATE_MIN_LONG_EDGE', 800),

        /*
         * Variance-of-Laplacian floor. Deliberately low.
         *
         * Interiors in Douala are often dim, and a sharpness heuristic that
         * rejects dim rooms rejects honest listings. A false positive costs an
         * agent their listing; a false negative costs one soft photo. The
         * threshold catches "clearly unusable", never "not studio quality" —
         * tune it against `media.sharpness` on real uploads before raising it.
         */
        'min_sharpness' => (float) env('MEDIA_GATE_MIN_SHARPNESS', 12.0),

        /*
         * Maximum Hamming distance between two 64-bit hashes still counted as the
         * same image. 6 of 64 tolerates rescaling and recompression while leaving
         * genuinely different views of one room comfortably clear.
         */
        'duplicate_distance' => (int) env('MEDIA_GATE_DUPLICATE_DISTANCE', 6),
    ],

];
