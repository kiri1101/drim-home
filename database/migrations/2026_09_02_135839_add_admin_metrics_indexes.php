<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indexes for the two admin-dashboard aggregates that had no usable index (#33).
 *
 * The dashboard is now cached for a minute, so these do not have to make a
 * *hot* query fast — they exist so the once-a-minute rebuild does not degrade
 * into a pair of sequential scans of the two tables that grow fastest.
 *
 * `users.created_at` had no index at all: `0001_01_01_000000_create_users_table`
 * indexes `(email, phone)` and nothing else. Two dashboard widgets filter on it
 * (`new_last_7_days`, `new_last_30_days`) — and so does every page of the admin
 * user directory, which orders by `latest()`. One index, three call sites.
 *
 * `user_subscriptions` had `(user_id, status)` and `(ends_at)`. A btree is only
 * searchable from its leading column, so neither serves
 * `WHERE status = 'active' AND ends_at > now()` — the first because `status`
 * trails `user_id`, the second because it cannot narrow on status at all. The
 * composite leads with the equality predicate and closes with the range one,
 * which is the order a btree can actually walk.
 *
 * Built CONCURRENTLY per the standing rule from #90.
 */
return new class extends Migration
{
    /**
     * CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and
     * Laravel wraps PostgreSQL migrations in one by default.
     */
    public $withinTransaction = false;

    /**
     * @var list<array{0: string, 1: string, 2: string}>
     */
    private array $indexes = [
        ['users_created_at_index', 'users', 'created_at'],
        ['user_subscriptions_status_ends_at_index', 'user_subscriptions', 'status, ends_at'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as [$name, $table, $columns]) {
            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS {$name} ON {$table} ({$columns})");
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as [$name]) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }
};
