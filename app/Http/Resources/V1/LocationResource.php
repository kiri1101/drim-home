<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Location
 */
class LocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'parent' => new self($this->whenLoaded('parent')),
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'name' => $this->name,
            'lat' => $this->lat,
            'long' => $this->long,
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }
}
