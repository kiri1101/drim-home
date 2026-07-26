<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
 * @see plan/audit/performance-findings.md — MED-1
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->index(['user_id', 'conversation_id']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'conversation_id']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['updated_at']);
        });
    }
};
