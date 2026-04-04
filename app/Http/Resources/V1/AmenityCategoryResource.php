<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\AmenityCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AmenityCategory
 */
class AmenityCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'amenities' => AmenityResource::collection($this->whenLoaded('amenities')),
        ];
    }
}
