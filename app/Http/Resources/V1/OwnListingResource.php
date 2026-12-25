<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Services\Media\ListingMediaGate;
use Illuminate\Http\Request;

class OwnListingResource extends MarketActivityResource
{
    public function toArray(Request $request): array
    {
        $gate = app(ListingMediaGate::class);

        return [
            ...parent::toArray($request),
            'photos' => $gate->summary($gate->photosOf($this->resource)),
        ];
    }
}
