<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_id' => User::factory(),
            'type' => MessageType::TEXT,
            'body' => fake()->sentence(),
        ];
    }

    public function image(): static
    {
        return $this->state(fn () => [
            'type' => MessageType::IMAGE,
            'body' => null,
            'file_path' => 'chat/test/image.jpg',
            'file_name' => 'photo.jpg',
            'file_size' => 1024000,
            'mime_type' => 'image/jpeg',
        ]);
    }

    public function file(): static
    {
        return $this->state(fn () => [
            'type' => MessageType::FILE,
            'body' => null,
            'file_path' => 'chat/test/document.pdf',
            'file_name' => 'document.pdf',
            'file_size' => 2048000,
            'mime_type' => 'application/pdf',
        ]);
    }

    public function voiceNote(): static
    {
        return $this->state(fn () => [
            'type' => MessageType::VOICE_NOTE,
            'body' => null,
            'file_path' => 'chat/test/voice.ogg',
            'file_name' => 'voice.ogg',
            'file_size' => 512000,
            'mime_type' => 'audio/ogg',
        ]);
    }

    public function system(): static
    {
        return $this->state(fn () => [
            'type' => MessageType::SYSTEM,
            'sender_id' => null,
            'body' => 'Visit booked successfully.',
        ]);
    }

    public function edited(): static
    {
        return $this->state(fn () => [
            'edited_at' => now(),
        ]);
    }

    public function deleted(?User $deletedBy = null): static
    {
        return $this->state(fn () => [
            'deleted_by' => $deletedBy?->id ?? User::factory(),
            'deleted_at' => now(),
        ]);
    }
}
