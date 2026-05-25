<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Message;
use App\Models\User;

/**
 * Messages can only be edited or deleted by their original sender. Whether the
 * action is then valid (e.g. only text messages are editable) is a business
 * rule enforced in ChatService, not here.
 */
class MessagePolicy
{
    public function update(User $user, Message $message): bool
    {
        return $message->sender_id === $user->id;
    }

    public function delete(User $user, Message $message): bool
    {
        return $message->sender_id === $user->id;
    }
}
