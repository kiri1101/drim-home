<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-image quality signals, computed once in the pipeline and enforced later
 * at publish time.
 *
 * Split deliberately: computing a hash or a sharpness score needs a decode, and
 * decoding is the work #114 moved off the request. Publish then reads two
 * columns instead of opening ten files.
 *
 * Runs outside a transaction for CREATE INDEX CONCURRENTLY (epic #83 invariant).
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            /*
             * 64-bit difference hash, stored as 16 hex characters.
             *
             * Not a cryptographic digest: two photos of the same room differ by a
             * few bits, which is the whole point — an exact-match column could not
             * catch a re-upload that was recompressed or resized on the way in.
             * Comparison is Hamming distance, so this is never queried for
             * equality and needs no index.
             */
            $table->char('perceptual_hash', 16)->nullable()->after('height');

            /*
             * Variance of the Laplacian on a downscaled greyscale copy. Higher is
             * sharper. Unitless and content-dependent, so it is stored rather than
             * thresholded here — the threshold is config, and the raw number stays
             * available for tuning it against real uploads.
             */
            $table->float('sharpness')->nullable()->after('perceptual_hash');
        });

        /*
         * Duplicate detection compares an incoming hash against the other photos
         * on the same property, so the lookup is by parent, not by hash.
         */
        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS media_hash_lookup_index
                ON media (mediable_type, mediable_id)
             WHERE perceptual_hash IS NOT NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_hash_lookup_index');

        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn(['perceptual_hash', 'sharpness']);
        });
    }
};
