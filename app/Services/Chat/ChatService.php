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
use Illuminate\Support\Str;

class ChatService
{
    /**
     * Create a conversation linked to a visit or listing.
     *
     * @param  array<string, mixed>  $data
     */
    public function createConversation(User $user, array $data): Conversation
    {
        try {
            return DB::transaction(function () use ($user, $data) {
                $visitId = null;
                $marketActivityId = null;
                $otherUserId = null;

                if (! empty($data['visit_id'])) {
                    $visit = Visit::where('uuid', $data['visit_id'])->firstOrFail();

                    // Authorize before the duplicate short-circuit below. That branch
                    // returns the conversation with participants.user + latestMessage
                    // eager-loaded, so running it first handed the whole envelope to
                    // anyone holding the visit UUID (audit QUAL-1).
                    if ($user->id !== $visit->renter_id && $user->id !== $visit->agent_id) {
                        throw new AuthorizationException('You are not a party to this visit.');
                    }

                    // Prevent duplicate conversation for same visit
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

                    // Prevent duplicate conversation for same user + listing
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
            // Lost a race creating the conversation for this visit — the
            // conversations.visit_id unique index rejected the duplicate, so
            // return the conversation the winning request created.
            if (empty($data['visit_id'])) {
                throw $e;
            }

            $visit = Visit::where('uuid', $data['visit_id'])->firstOrFail();

            return Conversation::where('visit_id', $visit->id)
                ->firstOrFail()
                ->load(['participants.user', 'latestMessage']);
        }
    }

    /**
     * List conversations for a user with latest message and unread count.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listConversations(User $user, array $filters = []): LengthAwarePaginator
    {
        return Conversation::query()
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id)->whereNull('deleted_at'))
            ->with(['participants.user', 'latestMessage.sender', 'visit', 'marketActivity.currency', 'marketActivity.country'])
            ->latest('updated_at')
            ->paginate(min((int) ($filters['per_page'] ?? 20), 100));
    }

    /**
     * Show a single conversation with participants.
     */
    public function showConversation(Conversation $conversation, User $user): Conversation
    {
        $this->ensureParticipant($conversation, $user);

        return $conversation->load(['participants.user', 'visit', 'marketActivity']);
    }

    /**
     * Mark a conversation as read for the given user.
     */
    public function markAsRead(Conversation $conversation, User $user): ConversationParticipant
    {
        $participant = $this->ensureParticipant($conversation, $user);
        $participant->update(['last_read_at' => now()]);

        return $participant;
    }

    /**
     * Broadcast a typing indicator to the conversation.
     *
     * Lives here rather than in the controller so it passes through the same
     * ensureParticipant() gate as every other conversation action; firing the
     * events directly let a non-participant spoof a typing indicator at real
     * participants and confirm a conversation UUID existed (audit SEC-10/QUAL-15).
     */
    public function broadcastTyping(Conversation $conversation, User $user, bool $started): void
    {
        $this->ensureParticipant($conversation, $user);

        event($started
            ? new TypingStarted($conversation, $user)
            : new TypingStopped($conversation, $user));
    }

    /**
     * List messages in a conversation with cursor pagination.
     *
     * @param  array<string, mixed>  $filters
     */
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

    /**
     * Send a message in a conversation.
     *
     * @param  array<string, mixed>  $data
     */
    public function sendMessage(Conversation $conversation, User $user, array $data): Message
    {
        $this->ensureParticipant($conversation, $user);

        $type = MessageType::from($data['type']);
        $fileData = [];

        if ($type->isMedia() && isset($data['file'])) {
            $fileData = $this->storeFile($conversation, $data['file']);
        }

        $message = $conversation->messages()->create([
            'sender_id' => $user->id,
            'type' => $type,
            'body' => $data['body'] ?? null,
            ...$fileData,
        ]);

        $conversation->touch();

        $message->load('sender');

        event(new MessageSent($message));

        return $message;
    }

    /**
     * Edit a text message. Sender-only authorization is enforced by
     * MessagePolicy at the controller boundary.
     *
     * @param  array<string, mixed>  $data
     */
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

    /**
     * Soft-delete a message. Sender-only authorization is enforced by
     * MessagePolicy at the controller boundary. Retained for dispute
     * investigation.
     */
    public function deleteMessage(Message $message, User $user): Message
    {
        $message->update(['deleted_by' => $user->id]);
        $message->delete();

        event(new MessageDeleted($message));

        return $message;
    }

    /**
     * Send a system message (no sender).
     */
    public function sendSystemMessage(Conversation $conversation, string $body): Message
    {
        $message = $conversation->messages()->create([
            'sender_id' => null,
            'type' => MessageType::SYSTEM,
            'body' => $body,
        ]);

        $conversation->touch();

        event(new MessageSent($message));

        return $message;
    }

    /**
     * Verify the user is an active participant in the conversation.
     */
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

    /**
     * Store an uploaded file and return file metadata.
     *
     * @return array<string, mixed>
     */
    private function storeFile(Conversation $conversation, UploadedFile $file): array
    {
        $extension = $file->getClientOriginalExtension();
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = "chat/{$conversation->uuid}/{$filename}";

        Storage::disk('local')->put($path, $file->getContent());

        return [
            'file_path' => $path,
            'file_name' => $file->getClientOriginalName(),
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
        ];
    }
}
