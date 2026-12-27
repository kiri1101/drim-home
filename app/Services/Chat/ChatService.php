<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Enums\MessageType;
use App\Events\Chat\MessageDeleted;
use App\Events\Chat\MessageEdited;
use App\Events\Chat\MessageSent;
use App\Events\Chat\TypingStarted;
use App\Events\Chat\TypingStopped;
use App\Exceptions\BusinessRuleException;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\MarketActivity;
use App\Models\Message;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ChatService
{
    public function createConversation(User $user, array $data): Conversation
    {
        try {
            return DB::transaction(function () use ($user, $data) {
                $visitId = null;
                $marketActivityId = null;
                $otherUserId = null;

                if (! empty($data['visit_id'])) {
                    $visit = Visit::where('uuid', $data['visit_id'])->firstOrFail();

                    if ($user->id !== $visit->renter_id && $user->id !== $visit->agent_id) {
                        throw new AuthorizationException('You are not a party to this visit.');
                    }

                    $existing = Conversation::where('visit_id', $visit->id)->first();
                    if ($existing) {
                        return $existing->load(['participants.user', 'latestMessage']);
                    }

                    $visitId = $visit->id;
                    $otherUserId = $user->id === $visit->renter_id ? $visit->agent_id : $visit->renter_id;
                } elseif (! empty($data['market_activity_id'])) {
                    $listing = MarketActivity::where('uuid', $data['market_activity_id'])->firstOrFail();

                    if ($user->id === $listing->user_id) {
                        throw new BusinessRuleException('Cannot start a conversation on your own listing.', 'CANNOT_MESSAGE_OWN_LISTING');
                    }

                    $existing = Conversation::where('market_activity_id', $listing->id)
                        ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
                        ->first();
                    if ($existing) {
                        return $existing->load(['participants.user', 'latestMessage']);
                    }

                    $marketActivityId = $listing->id;
                    $otherUserId = $listing->user_id;
                } else {
                    throw new BusinessRuleException('Either visit_id or market_activity_id is required.', 'MISSING_CONVERSATION_TARGET');
                }

                $conversation = Conversation::create([
                    'visit_id' => $visitId,
                    'market_activity_id' => $marketActivityId,
                ]);

                $conversation->participants()->createMany([
                    ['user_id' => $user->id],
                    ['user_id' => $otherUserId],
                ]);

                return $conversation->load(['participants.user', 'latestMessage']);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $e) {
            if (empty($data['visit_id'])) {
                throw $e;
            }

            $visit = Visit::where('uuid', $data['visit_id'])->firstOrFail();

            return Conversation::where('visit_id', $visit->id)
                ->firstOrFail()
                ->load(['participants.user', 'latestMessage']);
        }
    }

    public function listConversations(User $user, array $filters = []): LengthAwarePaginator
    {
        return Conversation::query()
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id)->whereNull('deleted_at'))
            ->with(['participants.user', 'latestMessage.sender', 'visit', 'marketActivity.currency', 'marketActivity.country'])
            ->latest('updated_at')
            ->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    public function showConversation(Conversation $conversation, User $user): Conversation
    {
        $this->ensureParticipant($conversation, $user);

        return $conversation->load(['participants.user', 'visit', 'marketActivity']);
    }

    public function markAsRead(Conversation $conversation, User $user): ConversationParticipant
    {
        $participant = $this->ensureParticipant($conversation, $user);
        $participant->update(['last_read_at' => now()]);

        return $participant;
    }

    public function broadcastTyping(Conversation $conversation, User $user, bool $started): void
    {
        $this->ensureParticipant($conversation, $user);

        event($started
            ? new TypingStarted($conversation, $user)
            : new TypingStopped($conversation, $user));
    }

    public function listMessages(Conversation $conversation, User $user, array $filters = []): CursorPaginator
    {
        $this->ensureParticipant($conversation, $user);

        return $conversation->messages()
            ->with('sender')
            ->orderBy('created_at', 'desc')
            ->cursorPaginate(
                perPage: min((int) ($filters['per_page'] ?? 30), 100),
            );
    }

    public function sendMessage(Conversation $conversation, User $user, array $data): Message
    {
        $this->ensureParticipant($conversation, $user);

        $type = MessageType::from($data['type']);
        $file = $type->isMedia() ? ($data['file'] ?? null) : null;
        $fileData = $file === null ? [] : $this->describeFile($conversation, $file);

        try {
            $file?->store("chat/{$conversation->uuid}", config('chat.disk'));

            $message = $this->addMessage($conversation, [
                'sender_id' => $user->id,
                'type' => $type,
                'body' => $data['body'] ?? null,
                ...$fileData,
            ]);
        } catch (Throwable $failure) {
            if ($file !== null) {
                rescue(fn (): bool => Storage::disk(config('chat.disk'))->delete($fileData['file_path']));
            }

            throw $failure;
        }

        $message->load('sender');

        event(new MessageSent($message));

        return $message;
    }

    public function editMessage(Message $message, array $data): Message
    {
        if ($message->type !== MessageType::TEXT) {
            throw new BusinessRuleException('Only text messages can be edited.', 'MESSAGE_NOT_EDITABLE');
        }

        $message->update([
            'body' => $data['body'],
            'edited_at' => now(),
        ]);

        $message->load('sender');

        event(new MessageEdited($message));

        return $message;
    }

    public function deleteMessage(Message $message, User $user): Message
    {
        $message->update(['deleted_by' => $user->id]);
        $message->delete();

        event(new MessageDeleted($message));

        return $message;
    }

    public function sendSystemMessage(Conversation $conversation, string $body): Message
    {
        $message = $this->addMessage($conversation, [
            'sender_id' => null,
            'type' => MessageType::SYSTEM,
            'body' => $body,
        ]);

        event(new MessageSent($message));

        return $message;
    }

    private function addMessage(Conversation $conversation, array $attributes): Message
    {
        return DB::transaction(function () use ($conversation, $attributes): Message {
            Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail(['id']);
            $conversation->touch();

            return $conversation->messages()->create($attributes);
        });
    }

    private function ensureParticipant(Conversation $conversation, User $user): ConversationParticipant
    {
        $participant = ConversationParticipant::where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->first();

        if (! $participant) {
            throw new AuthorizationException('You are not a participant of this conversation.');
        }

        return $participant;
    }

    private function describeFile(Conversation $conversation, UploadedFile $file): array
    {
        return [
            'file_path' => "chat/{$conversation->uuid}/{$file->hashName()}",
            'file_name' => $file->getClientOriginalName(),
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
        ];
    }
}
