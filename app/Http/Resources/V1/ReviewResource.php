<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Review
 */
class ReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'visit' => new VisitResource($this->whenLoaded('visit')),
            'reviewer' => new PublicUserResource($this->whenLoaded('reviewer')),
            'agent' => new PublicUserResource($this->whenLoaded('agent')),
            'listing_accuracy' => $this->listing_accuracy,
            'professionalism' => $this->professionalism,
            'hidden_fees' => $this->hidden_fees,
            'overall_rating' => $this->overall_rating,
            'comment' => $this->comment,
            'is_visible' => $this->when(
                $request->user()?->hasRole('admin'),
                $this->is_visible,
            ),
            'created_at' => $this->created_at,
        ];
    }
}
