<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\RenterSituation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RenterSituation
 */
class RenterSituationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'situation' => $this->situation->value,
            'situation_label' => $this->situation->label(),
            'searching_for' => $this->searching_for,
            'current_city' => $this->current_city,
            'current_neighborhood' => $this->current_neighborhood,
            'current_property_type' => $this->current_property_type,
            'current_rent' => $this->current_rent,
            'current_rent_currency' => $this->current_rent_currency,
            'extra_data' => $this->extra_data,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
