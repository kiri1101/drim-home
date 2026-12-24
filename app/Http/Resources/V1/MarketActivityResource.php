<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarketActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['currency', 'country']);

        return [
            'id' => $this->uuid,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'price' => $this->price,
            'currency' => new CurrencyResource($this->currency),
            'country' => [
                'iso_code' => $this->country->iso_code,
                'name' => $this->country->name,
            ],
            'visit_fee' => $this->visit_fee,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'available_from' => $this->available_from,
            'property' => new PropertyResource($this->whenLoaded('property')),
            'user' => new PublicUserResource($this->whenLoaded('user')),
            'media' => MediaResource::collection($this->whenLoaded('media')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
