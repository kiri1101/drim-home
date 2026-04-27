<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Visit
 */
class VisitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('currency');

        return [
            'id' => $this->uuid,
            'listing' => new MarketActivityResource($this->whenLoaded('marketActivity')),
            'renter' => new UserResource($this->whenLoaded('renter')),
            'agent' => new UserResource($this->whenLoaded('agent')),
            'scheduled_at' => $this->scheduled_at,
            'visit_fee' => $this->visit_fee,
            'currency' => new CurrencyResource($this->currency),
            'status' => $this->status,
            'escrow_status' => $this->escrow_status,
            'renter_confirmed_at' => $this->renter_confirmed_at,
            'agent_confirmed_at' => $this->agent_confirmed_at,
            'escrow_deadline_at' => $this->escrow_deadline_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
