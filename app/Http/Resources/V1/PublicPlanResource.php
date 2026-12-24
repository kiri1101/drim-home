<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\EnforcedFeature;
use App\Models\Feature;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'slug' => $this->slug,
            'name' => $this->name,
            'audience' => [
                'value' => $this->audience->value,
                'label' => $this->audience->label(),
            ],
            'tier_rank' => $this->tier_rank,
            'price' => $this->price,
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
            'billing_period' => [
                'value' => $this->billing_period->value,
                'label' => $this->billing_period->label(),
            ],
            'entitlements' => (object) $this->features
                ->whereIn('slug', EnforcedFeature::slugs())
                ->mapWithKeys(fn (Feature $feature): array => [
                    $feature->slug => json_decode($feature->pivot->value, true, flags: JSON_THROW_ON_ERROR),
                ])
                ->all(),
        ];
    }
}
