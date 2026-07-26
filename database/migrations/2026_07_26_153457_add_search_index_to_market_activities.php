<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
 * @see plan/audit/performance-findings.md — HIGH-2
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('market_activities', function (Blueprint $table) {
            $table->index(['country_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('market_activities', function (Blueprint $table) {
            $table->dropIndex(['country_id', 'status', 'created_at']);
        });
    }
};
