<?php

declare(strict_types=1);

use App\Enums\MessageType;
use App\Events\Chat\MessageDeleted;
use App\Events\Chat\MessageEdited;
use App\Events\Chat\MessageSent;
use App\Events\Chat\TypingStarted;
use App\Events\Chat\TypingStopped;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->sender = User::factory()->create();
    $this->receiver = User::factory()->create();
    $this->conversation = Conversation::factory()->create();
    $this->conversation->participants()->createMany([
        ['user_id' => $this->sender->id],
        ['user_id' => $this->receiver->id],
    ]);
});

it('dispatches MessageSent event when message is sent', function () {
    Event::fake([MessageSent::class]);

    $this->actingAs($this->sender)->postJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        ['type' => 'text', 'body' => 'Hello!'],
    );

    Event::assertDispatched(MessageSent::class, function ($event) {
        return $event->message->body === 'Hello!'
            && $event->message->conversation_id === $this->conversation->id;
    });
});

it('dispatches MessageEdited event when message is edited', function () {
    Event::fake([MessageEdited::class]);

    $message = Message::factory()->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
        'type' => MessageType::TEXT,
    ]);

    $this->actingAs($this->sender)->patchJson(
        "/api/v1/messages/{$message->uuid}",
        ['body' => 'Updated'],
    );

    Event::assertDispatched(MessageEdited::class, function ($event) use ($message) {
        return $event->message->id === $message->id;
    });
});

it('dispatches MessageDeleted event when message is deleted', function () {
    Event::fake([MessageDeleted::class]);

    $message = Message::factory()->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
    ]);

    $this->actingAs($this->sender)->deleteJson("/api/v1/messages/{$message->uuid}");

    Event::assertDispatched(MessageDeleted::class, function ($event) use ($message) {
        return $event->message->id === $message->id;
    });
});

// ── Typing indicator: audit findings SEC-10 (#20) / QUAL-15 (#21) ──
//
// `typing()` used to fire TypingStarted/TypingStopped without any participation
// check, so a non-participant could spoof a typing indicator at real
// participants and confirm that a conversation UUID exists. Every other
// conversation action goes through ChatService::ensureParticipant.

it('dispatches TypingStarted for a participant', function () {
    Event::fake([TypingStarted::class]);

    $this->actingAs($this->sender)
        ->postJson("/api/v1/conversations/{$this->conversation->uuid}/typing")
        ->assertSuccessful();

    Event::assertDispatched(TypingStarted::class, function ($event) {
        return $event->conversation->id === $this->conversation->id
            && $event->user->id === $this->sender->id;
    });
});

it('dispatches TypingStopped for a participant when started is false', function () {
    Event::fake([TypingStopped::class]);

    $this->actingAs($this->receiver)
        ->postJson("/api/v1/conversations/{$this->conversation->uuid}/typing", ['started' => false])
        ->assertSuccessful();

    Event::assertDispatched(TypingStopped::class, function ($event) {
        return $event->conversation->id === $this->conversation->id
            && $event->user->id === $this->receiver->id;
    });
});

it('does not broadcast typing for a non-participant', function () {
    Event::fake([TypingStarted::class, TypingStopped::class]);
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->postJson("/api/v1/conversations/{$this->conversation->uuid}/typing")
        ->assertForbidden();

    Event::assertNotDispatched(TypingStarted::class);
    Event::assertNotDispatched(TypingStopped::class);
});

it('does not broadcast a typing-stopped spoof for a non-participant', function () {
    Event::fake([TypingStarted::class, TypingStopped::class]);
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->postJson("/api/v1/conversations/{$this->conversation->uuid}/typing", ['started' => false])
        ->assertForbidden();

    Event::assertNotDispatched(TypingStopped::class);
});

it('does not broadcast typing for a participant who left the conversation', function () {
    Event::fake([TypingStarted::class]);

    // ensureParticipant ignores soft-deleted participant rows.
    $this->conversation->participants()->where('user_id', $this->receiver->id)->delete();

    $this->actingAs($this->receiver)
        ->postJson("/api/v1/conversations/{$this->conversation->uuid}/typing")
        ->assertForbidden();

    Event::assertNotDispatched(TypingStarted::class);
});

it('broadcasts MessageSent on the correct channel', function () {
    Event::fake([MessageSent::class]);

    $this->actingAs($this->sender)->postJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        ['type' => 'text', 'body' => 'Channel test'],
    );

    Event::assertDispatched(MessageSent::class, function ($event) {
        $channels = $event->broadcastOn();

        return count($channels) === 1
            && $channels[0]->name === 'private-conversation.'.$this->conversation->uuid;
    });
});
