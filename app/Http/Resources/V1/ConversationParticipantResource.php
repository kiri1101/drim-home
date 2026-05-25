<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\ConversationParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ConversationParticipant
 */
class ConversationParticipantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'user' => new PublicUserResource($this->whenLoaded('user')),
            'last_read_at' => $this->last_read_at,
            'joined_at' => $this->created_at,
        ];
    }
}
