<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase B feed indexes.
 *
 * `available_from` is one of three values SearchListingRequest accepts for
 * `sort_by` and had no index, so sorting by it sorted the whole filtered set.
 *
 * `media` carried two identical indexes on (mediable_type, mediable_id) —
 * `media_mediable_lookup_index` and `media_mediable_type_mediable_id_index`.
 * A duplicate costs a write on every media insert and serves no read the other
 * does not already serve.
 */
return new class extends Migration
{
    /**
     * CREATE/DROP INDEX CONCURRENTLY cannot run inside a transaction block, and
     * Laravel wraps PostgreSQL migrations in one by default.
     */
    public $withinTransaction = false;

    /**
     * Build the available_from index and drop the duplicate media index.
     */
    public function up(): void
    {
        // A failed concurrent build leaves an index marked indisvalid = false:
        // ignored by the planner, still maintained on write, and still visible
        // to IF NOT EXISTS — so a plain retry would succeed without building.
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS market_activities_available_from_index');
        DB::statement('CREATE INDEX CONCURRENTLY market_activities_available_from_index ON market_activities (available_from)');

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_mediable_lookup_index');
    }

    /**
     * Restore the duplicate media index and drop the available_from index.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS market_activities_available_from_index');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS media_mediable_lookup_index');
        DB::statement('CREATE INDEX CONCURRENTLY media_mediable_lookup_index ON media (mediable_type, mediable_id)');
    }
};
