<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CampaignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'slug' => $this->slug,
            'name' => $this->name,
            'type' => [
                'value' => $this->type->value,
                'label' => $this->type->label(),
            ],
            'plan' => $this->whenLoaded('plan', fn () => [
                'id' => $this->plan->uuid,
                'name' => $this->plan->name,
                'audience' => $this->plan->audience?->value,
            ]),
            'config' => $this->config,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'is_active' => $this->is_active,
            'disabled_at' => $this->disabled_at,
            'is_live' => $this->isLive(),
            'grants_count' => $this->whenCounted('grants'),
            'created_at' => $this->created_at,
        ];
    }
}
