<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\MarketActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MarketActivity
 */
class MarketActivityResource extends JsonResource
{
    /**
     * `currency` and `country` are guaranteed fields, not optional embeds:
     * `market_activities.currency_id` and `.country_id` are both NOT NULL, so
     * every listing has both. They stay unconditional here rather than moving
     * behind `whenLoaded()` — gating a guaranteed field on eager-loading
     * discipline would turn any forgotten `with()` into a silently truncated
     * response, trading a performance bug for a contract bug.
     *
     * The `loadMissing` below is therefore a safety net, not the loading
     * strategy. Audit HIGH-1 (#29) added `currency`/`country` to all five list
     * queries plus `show()`, so it is a no-op on every collection path. What
     * remains are the single-model mutation responses, where it costs two
     * queries for one row instead of two per row.
     *
     * @return array<string, mixed>
     */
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
