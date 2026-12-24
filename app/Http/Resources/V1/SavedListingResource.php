<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavedListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'market_activity' => new MarketActivityResource($this->whenLoaded('marketActivity')),
            'created_at' => $this->created_at,
        ];
    }
}
