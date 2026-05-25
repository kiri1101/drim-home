<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\NotificationType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin view of a notification type.
 *
 * @mixin NotificationType
 */
class NotificationTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'category' => [
                'value' => $this->category->value,
                'label' => $this->category->label(),
            ],
            'default_channels' => $this->default_channels,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
        ];
    }
}
