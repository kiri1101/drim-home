<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Audit HIGH-2 (#30) — composite index for the geo-fenced listing browse.
 *
 * Every guest and non-admin browse runs
 *   WHERE status = 'active' AND country_id = ? ORDER BY created_at DESC
 * On PostgreSQL `foreignId()->constrained()` creates the foreign key but not
 * an index (unlike MySQL/InnoDB), so `country_id` was unindexed and none of
 * the existing indexes served this path: single-column `status` is barely
 * selective (most rows are active), and the `(property_id, status, type)`
 * composite leads with the wrong column.
 *
 * Column order is load-bearing. `country_id` leads because it is the only
 * equality predicate present on every request; `status` follows as the second
 * equality; `created_at` trails so the default ordering is satisfied by the
 * index itself rather than a sort node. Reordering these stops the index
 * serving the query.
 *
 * `created_at` is indexed ASC even though the query sorts DESC — a btree scans
 * backwards at no cost, so a separate DESC index would be redundant.
 *
 * ⚠️ Reworked before the first deploy onto populated data: `Schema::table()
 * ->index()` emits a plain `CREATE INDEX`, which holds an ACCESS EXCLUSIVE lock
 * on `market_activities` for the whole build. That table carries every listing
 * on the platform and this index exists to serve the *public browse*, so the
 * build would have taken the site down for exactly as long as it ran.
 *
 * Written as raw SQL because the schema builder has no `CONCURRENTLY`. The index
 * name is the one the builder generated, so environments that already ran the
 * original are unaffected and `tests/Feature/Performance/SearchIndexTest.php`
 * still matches.
 */
return new class extends Migration
{
    /**
     * CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and
     * Laravel wraps PostgreSQL migrations in one by default.
     */
    public $withinTransaction = false;

    private const INDEX = 'market_activities_country_id_status_created_at_index';

    public function up(): void
    {
        $this->dropInvalidNamesake(self::INDEX);

        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS '.self::INDEX.'
            ON market_activities (country_id, status, created_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::INDEX);
    }

    /**
     * A failed concurrent build leaves the index behind marked invalid: ignored
     * by the planner, still maintained on every write, and still visible to
     * `IF NOT EXISTS` — so a retry quietly succeeds without building anything.
     */
    private function dropInvalidNamesake(string $name): void
    {
        $invalid = DB::selectOne(
            'SELECT 1 FROM pg_class c
               JOIN pg_index i ON i.indexrelid = c.oid
              WHERE c.relname = ? AND i.indisvalid = false',
            [$name],
        );

        if ($invalid !== null) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }
};
