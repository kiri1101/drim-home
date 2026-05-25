<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\AdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AdminAuditLog
 */
class AdminAuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            // Stable slug (e.g. user.suspended); the frontend maps copy.
            'action' => $this->action,
            'admin' => new PublicUserResource($this->whenLoaded('admin')),
            'target' => $this->serializeTarget(),
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
        ];
    }

    /**
     * Surface the target as a {type, id} pair. Type is the short morph alias
     * the model stores; id is the target's uuid when the relation is loaded
     * and exposes one, else the raw key.
     *
     * @return array{type: string, id: string|int}|null
     */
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
