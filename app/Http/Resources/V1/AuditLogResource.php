<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'action' => $this->action,
            'actor' => new PublicUserResource($this->whenLoaded('actor')),
            'target' => $this->serializeTarget(),
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
        ];
    }

    private function serializeTarget(): ?array
    {
        if ($this->target_type === null) {
            return null;
        }

        $target = $this->whenLoaded('target');
        $id = is_object($target) && isset($target->uuid)
            ? $target->uuid
            : $this->target_id;

        return [
            'type' => class_basename($this->target_type),
            'id' => $id,
        ];
    }
}
