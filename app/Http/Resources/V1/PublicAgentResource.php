<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicAgentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new PublicUserResource($this->resource))->toArray($request),
            'trust' => $this->trustScore === null
                ? null
                : new TrustScoreResource($this->trustScore),
            'live_listings_count' => (int) ($this->live_listings_count ?? 0),
        ];
    }
}
