<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\UserGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @mixin UserGrant
 */
class GrantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'source' => [
                'value' => $this->source->value,
                'label' => $this->source->label(),
            ],
            'plan' => $this->whenLoaded('plan', fn () => [
                'id' => $this->plan->uuid,
                'name' => $this->plan->name,
                'audience' => $this->plan->audience?->value,
            ]),
            'campaign' => $this->whenLoaded('campaign', fn () => $this->campaign ? [
                'id' => $this->campaign->uuid,
                'slug' => $this->campaign->slug,
            ] : null),
            'reason' => $this->reason,
            'granted_at' => $this->granted_at,
            'expires_at' => $this->expires_at,
            'is_active' => $this->expires_at !== null && $this->expires_at->isAfter(Carbon::now()),
            'created_at' => $this->created_at,
        ];
    }
}
