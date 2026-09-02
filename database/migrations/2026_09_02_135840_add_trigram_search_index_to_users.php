<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trigram index behind the admin user search (#34).
 *
 * The search runs `ILIKE '%term%'`. A leading wildcard defeats a btree entirely,
 * so `users` — the fastest-growing table — was sequentially scanned on every
 * admin keystroke. `pg_trgm` fixes that: a GIN index over the string's trigrams
 * can answer an infix match.
 *
 * **One expression index, not four column indexes.** Indexing `first_name`,
 * `last_name`, `email` and `phone` separately would also work (Postgres would
 * BitmapOr the four scans), but GIN maintenance is not cheap and `users` is
 * written on every signup and profile edit. Concatenating collapses that to one
 * index and one scan — and as a side effect makes `"jane doe"` match a row whose
 * first and last names are stored separately, which is what an admin actually
 * types. The `' '` separator is what stops a term matching across a field
 * boundary.
 *
 * ⚠️ Two constraints that make the obvious spelling wrong:
 *
 * 1. **`concat_ws` cannot be used here.** It is STABLE, not IMMUTABLE
 *    (`pg_proc.provolatile = 's'`), because it depends on type-output functions,
 *    and PostgreSQL only indexes immutable expressions. `||` (`textcat`) is
 *    immutable, so the concatenation is spelled by hand.
 * 2. **`phone` is nullable and `NULL || 'x'` is `NULL`**, which would collapse
 *    the whole expression to NULL and silently exclude every phoneless user from
 *    every search. Hence `coalesce(phone, '')`. The other three columns are NOT
 *    NULL, so they need no wrapping.
 *
 * ⚠️ An expression index is only consulted when the query is written against the
 * *same* expression. The literal below is duplicated in {@see User::SEARCH_EXPRESSION}
 * — a migration is a historical record and must not read a constant that can be
 * edited later. `tests/Feature/Admin/AdminUserSearchIndexTest.php` EXPLAINs the
 * real query and fails if the two ever drift apart.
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

    public function up(): void
    {
        // pg_trgm is a trusted extension on PostgreSQL 13+, so the database
        // owner can install it without superuser rights.
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        DB::statement(<<<'SQL'
            CREATE INDEX CONCURRENTLY IF NOT EXISTS users_search_trgm_index
            ON users
            USING gin ((first_name || ' ' || last_name || ' ' || email || ' ' || coalesce(phone, '')) gin_trgm_ops)
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS users_search_trgm_index');

        // The extension is deliberately left installed: it is shared, cheap to
        // keep, and dropping it would cascade into anything else that adopts it.
    }
};
