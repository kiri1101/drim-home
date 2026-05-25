<?php

declare(strict_types=1);

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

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

// ── Send Messages ───────────────────────────────────────────────

it('sends a text message', function () {
    $response = $this->actingAs($this->sender)->postJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        ['type' => 'text', 'body' => 'Hello!'],
    );

    $response->assertCreated()
        ->assertJsonPath('data.type.value', 'text')
        ->assertJsonPath('data.body', 'Hello!');

    $this->assertDatabaseHas('messages', [
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
        'type' => 'text',
        'body' => 'Hello!',
    ]);
});

it('sends an image message with file upload', function () {
    Storage::fake('local');

    $response = $this->actingAs($this->sender)->postJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        [
            'type' => 'image',
            'file' => UploadedFile::fake()->image('photo.jpg', 800, 600),
        ],
    );

    $response->assertCreated()
        ->assertJsonPath('data.type.value', 'image')
        ->assertJsonPath('data.file_name', 'photo.jpg');
});

it('sends a voice note with file upload', function () {
    Storage::fake('local');

    $response = $this->actingAs($this->sender)->postJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        [
            'type' => 'voice_note',
            'file' => UploadedFile::fake()->create('voice.ogg', 500, 'audio/ogg'),
        ],
    );

    $response->assertCreated()
        ->assertJsonPath('data.type.value', 'voice_note');
});

it('rejects oversized file upload', function () {
    Storage::fake('local');

    $response = $this->actingAs($this->sender)->postJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        [
            'type' => 'file',
            'file' => UploadedFile::fake()->create('huge.pdf', 11000), // 11MB > 10MB limit
        ],
    );

    $response->assertUnprocessable();
});

it('cannot send system message type via API', function () {
    $response = $this->actingAs($this->sender)->postJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        ['type' => 'system', 'body' => 'Fake system message'],
    );

    $response->assertUnprocessable();
});

// ── List Messages ───────────────────────────────────────────────

it('lists messages with cursor pagination', function () {
    Message::factory()->count(5)->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
    ]);

    $response = $this->actingAs($this->sender)->getJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
    );

    $response->assertOk()
        ->assertJsonCount(5, 'data');
});

it('non-participant cannot list messages', function () {
    $outsider = User::factory()->create();

    $response = $this->actingAs($outsider)->getJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
    );

    $response->assertForbidden();
});

// ── Edit Messages ───────────────────────────────────────────────

it('edits own text message', function () {
    $message = Message::factory()->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
        'type' => MessageType::TEXT,
        'body' => 'Original',
    ]);

    $response = $this->actingAs($this->sender)->patchJson(
        "/api/v1/messages/{$message->uuid}",
        ['body' => 'Edited'],
    );

    $response->assertOk()
        ->assertJsonPath('data.body', 'Edited');

    expect($message->fresh()->edited_at)->not->toBeNull();
});

it('cannot edit another users message', function () {
    $message = Message::factory()->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
    ]);

    $response = $this->actingAs($this->receiver)->patchJson(
        "/api/v1/messages/{$message->uuid}",
        ['body' => 'Hacked'],
    );

    $response->assertForbidden();
});

it('cannot edit non-text message', function () {
    $message = Message::factory()->image()->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
    ]);

    $response = $this->actingAs($this->sender)->patchJson(
        "/api/v1/messages/{$message->uuid}",
        ['body' => 'Should fail'],
    );

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'MESSAGE_NOT_EDITABLE');
});

// ── Delete Messages ─────────────────────────────────────────────

it('deletes own message with soft delete', function () {
    $message = Message::factory()->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
    ]);

    $response = $this->actingAs($this->sender)->deleteJson("/api/v1/messages/{$message->uuid}");

    $response->assertOk();
    expect(Message::find($message->id))->toBeNull(); // soft-deleted, not visible via normal query
    expect(Message::withTrashed()->find($message->id))->not->toBeNull(); // still in DB
    $this->assertDatabaseHas('messages', [
        'id' => $message->id,
        'deleted_by' => $this->sender->id,
    ]);
});

it('cannot delete another users message', function () {
    $message = Message::factory()->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
    ]);

    $response = $this->actingAs($this->receiver)->deleteJson("/api/v1/messages/{$message->uuid}");

    $response->assertForbidden();
});

it('deleted message not visible in list but exists in database', function () {
    $message = Message::factory()->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
    ]);

    $this->actingAs($this->sender)->deleteJson("/api/v1/messages/{$message->uuid}");

    $response = $this->actingAs($this->sender)->getJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
    );

    $response->assertOk()->assertJsonCount(0, 'data');

    // But the message still exists in the DB (for disputes)
    $this->assertDatabaseHas('messages', ['id' => $message->id]);
});

// ── Non-participant ─────────────────────────────────────────────

it('non-participant cannot send message', function () {
    $outsider = User::factory()->create();

    $response = $this->actingAs($outsider)->postJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        ['type' => 'text', 'body' => 'Intruder!'],
    );

    $response->assertForbidden();
});

// ── System messages ─────────────────────────────────────────────

it('system message has null sender', function () {
    $message = Message::factory()->system()->create([
        'conversation_id' => $this->conversation->id,
    ]);

    expect($message->sender_id)->toBeNull();
    expect($message->type)->toBe(MessageType::SYSTEM);
});
