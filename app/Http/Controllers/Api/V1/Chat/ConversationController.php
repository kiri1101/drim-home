<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Chat;

use App\Events\Chat\TypingStarted;
use App\Events\Chat\TypingStopped;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\CreateConversationRequest;
use App\Http\Requests\Chat\ListConversationsRequest;
use App\Http\Resources\V1\ConversationResource;
use App\Models\Conversation;
use App\Services\Chat\ChatService;
use Illuminate\Http\JsonResponse;

class ConversationController extends Controller
{
    public function __construct(
        private ChatService $chatService,
    ) {}

    /**
     * List conversations for the authenticated user.
     */
    public function index(ListConversationsRequest $request): JsonResponse
    {
        $conversations = $this->chatService->listConversations($request->user(), $request->validated());

        return response()->json(
            ConversationResource::collection($conversations)->response()->getData(true),
        );
    }

    /**
     * Create a new conversation.
     */
    public function store(CreateConversationRequest $request): JsonResponse
    {
        $conversation = $this->chatService->createConversation($request->user(), $request->validated());

        return response()->json([
            'data' => new ConversationResource($conversation),
            'message' => 'Conversation created.',
        ], 201);
    }

    /**
     * Show a single conversation with participants.
     */
    public function show(Conversation $conversation): JsonResponse
    {
        $conversation = $this->chatService->showConversation($conversation, request()->user());

        return response()->json([
            'data' => new ConversationResource($conversation),
        ]);
    }

    /**
     * Mark a conversation as read for the authenticated user.
     */
    public function markRead(Conversation $conversation): JsonResponse
    {
        $this->chatService->markAsRead($conversation, request()->user());

        return response()->json([
            'message' => 'Conversation marked as read.',
        ]);
    }

    /**
     * Broadcast typing indicator.
     */
    public function typing(Conversation $conversation): JsonResponse
    {
        $user = request()->user();
        $started = request()->boolean('started', true);

        if ($started) {
            event(new TypingStarted($conversation, $user));
        } else {
            event(new TypingStopped($conversation, $user));
        }

        return response()->json(['status' => 'ok']);
    }
}
