<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\CreateConversationRequest;
use App\Http\Requests\Chat\ListConversationsRequest;
use App\Http\Resources\V1\ConversationResource;
use App\Models\Conversation;
use App\Services\Chat\ChatService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class ConversationController extends Controller
{
    public function __construct(
        private ChatService $chatService,
    ) {}

    #[Endpoint(title: 'List conversations for the authenticated user')]
    public function index(ListConversationsRequest $request): JsonResponse
    {
        $conversations = $this->chatService->listConversations($request->user(), $request->validated());

        return response()->json(
            ConversationResource::collection($conversations)->response()->getData(true),
        );
    }

    #[Endpoint(title: 'Create a new conversation')]
    public function store(CreateConversationRequest $request): JsonResponse
    {
        $conversation = $this->chatService->createConversation($request->user(), $request->validated());

        return response()->json([
            'data' => new ConversationResource($conversation),
            'message' => 'Conversation created.',
        ], 201);
    }

    #[Endpoint(title: 'Show a single conversation with participants')]
    public function show(Conversation $conversation): JsonResponse
    {
        $conversation = $this->chatService->showConversation($conversation, request()->user());

        return response()->json([
            'data' => new ConversationResource($conversation),
        ]);
    }

    #[Endpoint(title: 'Mark a conversation as read for the authenticated user')]
    public function markRead(Conversation $conversation): JsonResponse
    {
        $this->chatService->markAsRead($conversation, request()->user());

        return response()->json([
            'message' => 'Conversation marked as read.',
        ]);
    }

    #[Endpoint(title: 'Broadcast typing indicator')]
    public function typing(Conversation $conversation): JsonResponse
    {
        $this->chatService->broadcastTyping(
            $conversation,
            request()->user(),
            request()->boolean('started', true),
        );

        return response()->json(['status' => 'ok']);
    }
}
