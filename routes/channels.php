<?php

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id) {
    return $user->id === $id;
});

Broadcast::channel('conversation.{uuid}', function (User $user, string $uuid) {
    $conversation = Conversation::where('uuid', $uuid)->first();

    if (! $conversation) {
        return false;
    }

    return ConversationParticipant::where('conversation_id', $conversation->id)
        ->where('user_id', $user->id)
        ->whereNull('deleted_at')
        ->exists();
});
