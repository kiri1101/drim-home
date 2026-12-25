<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'owner' => new PublicUserResource($this->whenLoaded('owner')),
            'title' => $this->title,
            'description' => $this->description,
            'bedrooms' => $this->bedrooms,
            'bathrooms' => $this->bathrooms,
            'toilets' => $this->toilets,
            'size' => $this->size,
            'is_furnished' => $this->is_furnished,
            'property_type' => new PropertyTypeResource($this->whenLoaded('propertyType')),
            'location' => new LocationResource($this->whenLoaded('location')),
            'amenities' => AmenityResource::collection($this->whenLoaded('amenities')),
            'media' => MediaResource::collection($this->whenLoaded('media')),
            'media_count' => $this->when(
                $this->media_count !== null,
                fn (): int => (int) $this->media_count,
            ),
            'media_pending_count' => $this->when(
                $this->photos_on_their_way_count !== null,
                fn (): int => (int) $this->photos_on_their_way_count,
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
