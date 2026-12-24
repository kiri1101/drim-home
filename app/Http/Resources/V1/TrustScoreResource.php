<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrustScoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'user' => new PublicUserResource($this->whenLoaded('user')),
            'score' => $this->score,
            'total_reviews' => $this->total_reviews,
            'avg_rating' => $this->avg_rating,
            'is_trusted' => $this->isTrusted(),
            'last_computed_at' => $this->last_computed_at,
        ];
    }
}
