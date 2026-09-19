<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\EnforcedFeature;
use App\Models\Feature;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A plan as the pricing page sees it (#132).
 *
 * Differs from PlanResource, which is the admin's and the subscriber's view, in
 * what it leaves out:
 *
 * - **Only enforced entitlements** (EnforcedFeature). PlanResource returns every
 *   seeded feature, most of which gate nothing, and pricing must not sell those
 *   (#130).
 * - **No description.** It is English-only, seeder-owned sales copy. The client
 *   renders its own, translated, from the entitlements.
 *
 * `entitlements` is always a JSON object, `{}` when empty, so a client reads
 * `entitlements.max_active_listings` without special-casing a list.
 *
 * @mixin Plan
 */
class PublicPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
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
