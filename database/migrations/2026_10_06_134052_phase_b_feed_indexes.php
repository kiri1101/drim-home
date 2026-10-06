<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase B feed indexes.
 *
 * `available_from` is one of three values SearchListingRequest accepts for
 * `sort_by` and had no index, so sorting by it sorted the whole filtered set.
 * The index is `(available_from, id)` rather than `(available_from)` because the
 * feed breaks ties on `id` in the sort's own direction: `available_from` is a
 * DATE, so many listings share a value, and without a tiebreaker OFFSET
 * pagination repeats or skips them. The composite serves that whole ORDER BY in
 * either direction (a btree scans backwards for free), and it is exactly the key
 * a later move to keyset pagination needs.
 *
 * `media` carried two identical indexes on (mediable_type, mediable_id) —
 * `media_mediable_lookup_index` and `media_mediable_type_mediable_id_index`.
 * A duplicate costs a write on every media insert and serves no read the other
 * does not already serve. The survivor is the `morphs()` default,
 * `media_mediable_type_mediable_id_index`.
 */
return new class extends Migration
{
    /**
     * CREATE/DROP INDEX CONCURRENTLY cannot run inside a transaction block, and
     * Laravel wraps PostgreSQL migrations in one by default.
     */
    public $withinTransaction = false;

    private const AVAILABLE_FROM_INDEX = 'market_activities_available_from_id_index';

    private const DUPLICATE_MEDIA_INDEX = 'media_mediable_lookup_index';

    /**
     * Build the (available_from, id) index and drop the duplicate media index.
     */
    public function up(): void
    {
        // A failed concurrent build leaves an index marked indisvalid = false:
        // ignored by the planner, still maintained on write, and still visible
        // to IF NOT EXISTS — so a plain retry would succeed without building.
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::AVAILABLE_FROM_INDEX);
        DB::statement('CREATE INDEX CONCURRENTLY '.self::AVAILABLE_FROM_INDEX.' ON market_activities (available_from, id)');

        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::DUPLICATE_MEDIA_INDEX);
    }

    /**
     * Restore the duplicate media index and drop the (available_from, id) index.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::AVAILABLE_FROM_INDEX);

        // Same invalid-namesake trap as up(), in the other direction.
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::DUPLICATE_MEDIA_INDEX);
        DB::statement('CREATE INDEX CONCURRENTLY '.self::DUPLICATE_MEDIA_INDEX.' ON media (mediable_type, mediable_id)');
    }
};
