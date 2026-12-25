<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\EditMessageRequest;
use App\Http\Requests\Chat\ListMessagesRequest;
use App\Http\Requests\Chat\SendMessageRequest;
use App\Http\Resources\V1\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Chat\ChatService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MessageController extends Controller
{
    public function __construct(
        private ChatService $chatService,
    ) {}

    #[Endpoint(title: 'List messages in a conversation (cursor-paginated)')]
    public function index(ListMessagesRequest $request, Conversation $conversation): JsonResponse
    {
        $messages = $this->chatService->listMessages($conversation, $request->user(), $request->validated());

        return response()->json(
            MessageResource::collection($messages)->response()->getData(true),
        );
    }

    #[Endpoint(title: 'Send a message in a conversation')]
    public function store(SendMessageRequest $request, Conversation $conversation): JsonResponse
    {
        $message = $this->chatService->sendMessage($conversation, $request->user(), $request->validated());

        return response()->json([
            'data' => new MessageResource($message),
            'message' => 'Message sent.',
        ], 201);
    }

    #[Endpoint(title: 'Edit a message')]
    public function update(EditMessageRequest $request, Message $message): JsonResponse
    {
        $this->authorize('update', $message);

        $message = $this->chatService->editMessage($message, $request->validated());

        return response()->json([
            'data' => new MessageResource($message),
            'message' => 'Message updated.',
        ]);
    }

    #[Endpoint(title: 'Delete a message (soft-delete, retained for disputes)')]
    public function destroy(Message $message): JsonResponse
    {
        $this->authorize('delete', $message);

        $this->chatService->deleteMessage($message, request()->user());

        return response()->json([
            'message' => 'Message deleted.',
        ]);
    }

    #[Endpoint(title: 'Download a file attached to a message')]
    public function download(Message $message): StreamedResponse
    {
        if (! $message->file_path) {
            abort(404, 'No file attached to this message.');
        }

        $user = request()->user();
        $isParticipant = $message->conversation->participants()
            ->where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->exists();

        if (! $isParticipant) {
            abort(403, 'You are not a participant of this conversation.');
        }

        return Storage::disk(config('chat.disk'))->download($message->file_path, $message->file_name);
    }
}
