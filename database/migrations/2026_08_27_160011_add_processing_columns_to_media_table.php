<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Media processing state, and the GPS rescued from EXIF before it is destroyed.
 *
 * `url` keeps its meaning for video and for anything not yet processed. For a
 * processed image it becomes the derivative *base key* — the variants themselves
 * are addressed by convention (`m/{uuid}/{width}.{ext}`) rather than stored, so
 * adding a width to the ladder needs no schema change and no backfill.
 *
 * **Runs outside a transaction.** `CREATE INDEX CONCURRENTLY` cannot run inside
 * one, and the epic #83 invariant is that every new index migration uses it —
 * a plain CREATE INDEX takes an ACCESS EXCLUSIVE lock for the whole build, which
 * on a populated `media` table blocks every listing read. The cost of running
 * outside a transaction is that a failure part-way leaves the earlier steps
 * applied, which is why each step below is individually re-runnable.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->timestamp('processed_at')->nullable()->after('size');
            $table->unsignedInteger('width')->nullable()->after('processed_at');
            $table->unsignedInteger('height')->nullable()->after('width');

            /*
             * Where the archival original lives on the private disk. Nullable
             * because rows created before this migration have their only copy
             * on the public disk, and because video is not processed.
             */
            $table->string('original_path')->nullable()->after('height');

            /*
             * GPS lifted out of EXIF at upload, before the metadata is stripped
             * (#114). Extracted rather than merely deleted: the coordinates are
             * a useful review signal, and they are only dangerous while they
             * remain attached to a downloadable file.
             *
             * 7 decimal places is ~1cm at the equator — far beyond what a phone
             * GPS resolves, and well within what the format can carry.
             */
            $table->decimal('exif_lat', 10, 7)->nullable()->after('original_path');
            $table->decimal('exif_long', 10, 7)->nullable()->after('exif_lat');
            $table->timestamp('exif_captured_at')->nullable()->after('exif_long');
        });

        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS media_mediable_lookup_index
                ON media (mediable_type, mediable_id)'
        );

        /*
         * Partial: the reprocess sweep asks exactly this question, and the
         * answer set shrinks toward empty as the backlog clears. Indexing the
         * whole column would grow forever to serve a query matching less and
         * less.
         */
        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS media_unprocessed_index
                ON media (id) WHERE processed_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_unprocessed_index');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_mediable_lookup_index');

        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn([
                'processed_at',
                'width',
                'height',
                'original_path',
                'exif_lat',
                'exif_long',
                'exif_captured_at',
            ]);
        });
    }
};
