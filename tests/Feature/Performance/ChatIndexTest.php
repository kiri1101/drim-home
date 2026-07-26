<?php

declare(strict_types=1);

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// ── Audit finding MED-1 (#31) — unindexed participant lookup ──────
//
// `listConversations` asks "every conversation this user takes part in":
//   WHERE EXISTS (SELECT 1 FROM conversation_participants
//                 WHERE conversation_id = conversations.id AND user_id = ?)
// The only index was unique(conversation_id, user_id). A btree can only be
// searched from its leading column, so that index serves `ensureParticipant`
// (which knows both ids) but cannot enumerate one user's rows — the lookup
// fell back to scanning the whole participants table, which grows with total
// platform conversations rather than with the user's own.
//
// Same root cause as HIGH-2 (#30): on PostgreSQL a foreign key does not
// create an index, unlike MySQL/InnoDB.

it('indexes conversation_participants on user_id first', function () {
    $matching = array_filter(
        indexDefinitionsFor('conversation_participants'),
        fn (string $definition): bool => str_contains($definition, '(user_id, conversation_id)'),
    );

    expect($matching)->not->toBeEmpty();
});

it('indexes conversations on updated_at to serve the inbox ordering', function () {
    // listConversations pages with latest('updated_at'); without an index that
    // is a sort over every conversation row on each request.
    $matching = array_filter(
        indexDefinitionsFor('conversations'),
        fn (string $definition): bool => str_contains($definition, '(updated_at)'),
    );

    expect($matching)->not->toBeEmpty();
});

it('can enumerate a user\'s conversations from an index', function () {
    // enable_seqscan=off removes the small-table shortcut so the plan reveals
    // whether an index *can* serve this access path at all. See SearchIndexTest
    // for why a plain "must not Seq Scan" assertion would prove nothing here.
    DB::statement('SET LOCAL enable_seqscan = off');

    $plan = collect(DB::select(
        'EXPLAIN SELECT * FROM conversation_participants WHERE user_id = 1'
    ))->pluck('QUERY PLAN')->implode("\n");

    expect($plan)->toContain('conversation_participants_user_id_conversation_id_index');
});

// ── Behaviour guard ───────────────────────────────────────────────

it('still lists only the conversations the user participates in', function () {
    $user = User::factory()->create();

    Conversation::factory()->withParticipants($user)->count(2)->create();
    Conversation::factory()->withParticipants()->count(3)->create();

    $this->actingAs($user)
        ->getJson('/api/v1/conversations')
        ->assertSuccessful()
        ->assertJsonCount(2, 'data');
});
