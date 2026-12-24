<?php

declare(strict_types=1);

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('indexes conversation_participants on user_id first', function () {
    $matching = array_filter(
        indexDefinitionsFor('conversation_participants'),
        fn (string $definition): bool => str_contains($definition, '(user_id, conversation_id)'),
    );

    expect($matching)->not->toBeEmpty();
});

it('indexes conversations on updated_at to serve the inbox ordering', function () {
    $matching = array_filter(
        indexDefinitionsFor('conversations'),
        fn (string $definition): bool => str_contains($definition, '(updated_at)'),
    );

    expect($matching)->not->toBeEmpty();
});

it('can enumerate a user\'s conversations from an index', function () {
    DB::statement('SET LOCAL enable_seqscan = off');

    $plan = collect(DB::select(
        'EXPLAIN SELECT * FROM conversation_participants WHERE user_id = 1'
    ))->pluck('QUERY PLAN')->implode("\n");

    expect($plan)->toContain('conversation_participants_user_id_conversation_id_index');
});

it('still lists only the conversations the user participates in', function () {
    $user = User::factory()->create();

    Conversation::factory()->withParticipants($user)->count(2)->create();
    Conversation::factory()->withParticipants()->count(3)->create();

    $this->actingAs($user)
        ->getJson('/api/v1/conversations')
        ->assertSuccessful()
        ->assertJsonCount(2, 'data');
});
