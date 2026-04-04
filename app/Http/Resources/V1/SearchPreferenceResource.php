<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\SearchPreference;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SearchPreference
 */
class SearchPreferenceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'property_type' => new PropertyTypeResource($this->whenLoaded('propertyType')),
            'location' => new LocationResource($this->whenLoaded('location')),
            'min_price' => $this->min_price,
            'max_price' => $this->max_price,
            'min_rooms' => $this->min_rooms,
            'is_furnished' => $this->is_furnished,
            'urgency' => $this->urgency?->value,
            'urgency_label' => $this->urgency?->label(),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
