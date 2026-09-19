<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An agent as a renter sees them on their public profile (#134).
 *
 * The public user shape — which already carries agency name, zones, years of
 * experience, bio and avatar, and no contact PII — plus the two things a renter
 * weighs an agent by: their trust score and how many homes they have live.
 *
 * `trust` is null when the agent has no trust_scores row yet, rather than a
 * base score invented on the way out: reading a public profile must not write a
 * row, and "no score yet" is a different thing to say than "50".
 *
 * @mixin User
 */
class PublicAgentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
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
