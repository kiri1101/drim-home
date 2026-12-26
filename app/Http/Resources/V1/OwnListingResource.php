<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\MarketActivityStatus;
use App\Services\Media\ListingMediaGate;
use Illuminate\Http\Request;

class OwnListingResource extends MarketActivityResource
{
    public function toArray(Request $request): array
    {
        $gate = app(ListingMediaGate::class);

        return [
            ...parent::toArray($request),
            'is_kept' => $this->status === MarketActivityStatus::ACTIVE && $this->kept_at !== null,
            'saves_count' => $this->whenHas('saves_count'),
            'visit_requests_count' => $this->whenHas('visit_requests_count'),
            'photos' => $gate->summary($gate->photosOf($this->resource)),
        ];
    }
}
