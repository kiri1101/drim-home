<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Audit MED-1 (#31) — index the chat inbox lookup.
 *
 * `ChatService::listConversations` asks for every conversation a given user
 * takes part in, which compiles to an EXISTS subquery filtering
 * `conversation_participants` by `user_id`. The only index on that table was
 * `unique(conversation_id, user_id)`, and a btree can only be searched from
 * its leading column: that index serves `ensureParticipant()` (which knows
 * both ids) but cannot enumerate one user's rows. The lookup therefore scanned
 * the whole participants table, which grows with *total platform*
 * conversations rather than with the user's own.
 *
 * Same root cause as HIGH-2 (#30): on PostgreSQL a foreign key does not create
 * an index, unlike MySQL/InnoDB.
 *
 * `(user_id, conversation_id)` rather than `(user_id)` alone so the index also
 * covers the join back to conversations without a heap fetch.
 *
 * `conversations.updated_at` backs the inbox ordering — the list pages with
 * `latest('updated_at')`, which without an index is a sort over every
 * conversation row on every request.
 *
 * ⚠️ Reworked before the first deploy onto populated data: `Schema::table()
 * ->index()` emits a plain `CREATE INDEX`, holding an ACCESS EXCLUSIVE lock on
 * each table for the whole build. Chat is the one surface where a stall is
 * immediately visible — a renter and an agent are mid-conversation — and
 * `conversations.updated_at` is written on every message sent, so the lock
 * blocks writes that are actively arriving rather than idle rows.
 *
 * Written as raw SQL because the schema builder has no `CONCURRENTLY`. Both
 * index names are the ones the builder generated, so environments that already
 * ran the original are unaffected and
 * `tests/Feature/Performance/ChatIndexTest.php` still matches.
 */
return new class extends Migration
{
    /**
     * CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and
     * Laravel wraps PostgreSQL migrations in one by default.
     */
    public $withinTransaction = false;

    /**
     * @var array<string, string> index name => table and column list
     */
    private array $indexes = [
        'conversation_participants_user_id_conversation_id_index' => 'conversation_participants (user_id, conversation_id)',
        'conversations_updated_at_index' => 'conversations (updated_at)',
    ];

    public function up(): void
    {
        foreach ($this->indexes as $name => $target) {
            $this->dropInvalidNamesake($name);

            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS {$name} ON {$target}");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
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
