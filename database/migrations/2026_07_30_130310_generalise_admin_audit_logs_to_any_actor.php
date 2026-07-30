<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The audit trail stops being admin-only.
 *
 * It was built in Phase 12.2 to record what administrators do. The forensic
 * questions that actually get asked in an incident are not all about admins —
 * "when did this account's email change, and to what" is the first thing anyone
 * looks for in a suspected takeover, and until now nothing recorded it.
 *
 * Two renames, both semantic rather than cosmetic:
 *
 * - `admin_id` → `actor_id`, and **nullable**. Some security-relevant events have
 *   no human behind them (a scheduled sweep, a rate-limiter trip), and a column
 *   named for a role that half its rows will not hold is a lie the next reader
 *   has to discover.
 * - `admin_audit_logs` → `audit_logs`, for the same reason one level up.
 *
 * Raw statements rather than `renameColumn()` + `change()`: this is a rename plus
 * a nullability change on a column carrying a foreign key, and spelling out the
 * three DDL steps is clearer than trusting the schema differ to produce them.
 * Index and constraint names keep their old prefixes, which is cosmetic — they
 * are not referenced anywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('admin_audit_logs', 'audit_logs');

        DB::statement('ALTER TABLE audit_logs RENAME COLUMN admin_id TO actor_id');
        DB::statement('ALTER TABLE audit_logs ALTER COLUMN actor_id DROP NOT NULL');
    }

    public function down(): void
    {
        // Rows written by a non-admin actor, or with no actor at all, cannot exist
        // under the old shape — the reverse is lossy by nature, so refuse rather
        // than silently discard them.
        $unrepresentable = DB::table('audit_logs')->whereNull('actor_id')->count();

        if ($unrepresentable > 0) {
            throw new RuntimeException(
                "Cannot reverse: {$unrepresentable} audit rows have no actor and the old column was NOT NULL."
            );
        }

        DB::statement('ALTER TABLE audit_logs ALTER COLUMN actor_id SET NOT NULL');
        DB::statement('ALTER TABLE audit_logs RENAME COLUMN actor_id TO admin_id');

        Schema::rename('audit_logs', 'admin_audit_logs');
    }
};
