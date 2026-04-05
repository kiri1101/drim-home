<?php

declare(strict_types=1);

use App\Enums\MessageType;
use App\Events\Chat\MessageDeleted;
use App\Events\Chat\MessageEdited;
use App\Events\Chat\MessageSent;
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
