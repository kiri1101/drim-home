<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a media file was pulled off the public disk because nothing visible
 * pointed at it any more (#113).
 *
 * A column rather than a filesystem check: the API has to answer "what can this
 * client fetch" on every listing render, and asking object storage once per
 * image per request is not a question worth paying for.
 *
 * Runs outside a transaction for CREATE INDEX CONCURRENTLY, per the epic #83
 * invariant.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->timestamp('concealed_at')->nullable()->after('processed_at');
        });

        /*
         * Partial, and the small side is the one worth indexing: concealed media
         * is the exception, and the restore sweep and any "what did we take down"
         * audit query both look for exactly these rows.
         */
        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS media_concealed_index
                ON media (id) WHERE concealed_at IS NOT NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_concealed_index');

        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn('concealed_at');
        });
    }
};
