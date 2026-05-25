<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'type' => [
                'value' => $this->type->value,
                'label' => $this->type->label(),
            ],
            'body' => $this->body,
            'sender' => new PublicUserResource($this->whenLoaded('sender')),
            'file_name' => $this->file_name,
            'file_size' => $this->file_size,
            'mime_type' => $this->mime_type,
            'file_url' => $this->when($this->file_path, fn () => route('api.v1.messages.download', $this->uuid)),
            'edited_at' => $this->edited_at,
            'created_at' => $this->created_at,
        ];
    }
}
