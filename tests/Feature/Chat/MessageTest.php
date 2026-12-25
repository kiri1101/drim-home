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
use Tests\Support\InMemoryBucket;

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

it('stores an attachment on the chat disk and hands it back to participants only', function () {
    config(['chat.disk' => 'r2_private']);
    Storage::fake('local');
    $bucket = InMemoryBucket::mount('r2_private');
    $file = UploadedFile::fake()->createWithContent('contrat.html', 'plain words')->mimeType('text/plain');

    $id = $this->actingAs($this->sender)->post(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        ['type' => 'file', 'file' => $file],
        ['Accept' => 'application/json'],
    )->assertCreated()->json('data.id');

    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and($bucket->objects)->toHaveCount(1)
        ->and($bucket->paths()[0])->toStartWith("chat/{$this->conversation->uuid}/")->toEndWith('.txt')
        ->and(array_values($bucket->acls))->toBe(['private']);

    $answer = $this->actingAs($this->receiver)->get("/api/v1/messages/{$id}/download")->assertOk();
    expect($answer->streamedContent())->toBe('plain words');

    $this->actingAs(User::factory()->create())->getJson("/api/v1/messages/{$id}/download")->assertForbidden();
});

it('leaves no attachment behind when its message cannot be saved', function () {
    config(['chat.disk' => 'r2_private']);
    $bucket = InMemoryBucket::mount('r2_private');
    Message::creating(fn () => throw new RuntimeException('no row'));

    try {
        $this->actingAs($this->sender)->postJson(
            "/api/v1/conversations/{$this->conversation->uuid}/messages",
            ['type' => 'image', 'file' => UploadedFile::fake()->image('photo.jpg')],
        )->assertServerError();
    } finally {
        Message::flushEventListeners();
        Message::clearBootedModels();
    }

    expect($bucket->paths())->toBe([]);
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
            'file' => UploadedFile::fake()->create('huge.pdf', 11000),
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

it('deletes own message with soft delete', function () {
    $message = Message::factory()->create([
        'conversation_id' => $this->conversation->id,
        'sender_id' => $this->sender->id,
    ]);

    $response = $this->actingAs($this->sender)->deleteJson("/api/v1/messages/{$message->uuid}");

    $response->assertOk();
    expect(Message::find($message->id))->toBeNull();
    expect(Message::withTrashed()->find($message->id))->not->toBeNull();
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

    $this->assertDatabaseHas('messages', ['id' => $message->id]);
});

it('non-participant cannot send message', function () {
    $outsider = User::factory()->create();

    $response = $this->actingAs($outsider)->postJson(
        "/api/v1/conversations/{$this->conversation->uuid}/messages",
        ['type' => 'text', 'body' => 'Intruder!'],
    );

    $response->assertForbidden();
});

it('system message has null sender', function () {
    $message = Message::factory()->system()->create([
        'conversation_id' => $this->conversation->id,
    ]);

    expect($message->sender_id)->toBeNull();
    expect($message->type)->toBe(MessageType::SYSTEM);
});
