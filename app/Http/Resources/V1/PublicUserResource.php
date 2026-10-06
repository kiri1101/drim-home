<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cross-user / public view of a User. This is the shape embedded everywhere one
 * user is shown to another — listings, agent reviews, trust scores, visits,
 * chat. It deliberately omits all contact PII (email, phone, verification
 * timestamps, social provider): on this platform contact is exchanged in-app
 * via chat and is NEVER surfaced cross-user. Contact details live only on the
 * self endpoints (`/auth/me`, `/user` via UserResource) and the admin detail
 * view (AdminUserResource).
 *
 * `trust` is present only when the caller eager-loads `trustScore`. The feed
 * relies on it, so ListingService::search() loads it; anything else embedding a
 * user without that relation simply omits the key.
 *
 * @mixin User
 */
class PublicUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),
            'profile' => $this->whenLoaded('profile', fn () => [
                'id' => $this->profile->uuid,
                'username' => $this->profile->username,
                'country' => $this->profile->relationLoaded('country') && $this->profile->country
                    ? [
                        'iso_code' => $this->profile->country->iso_code,
                        'name' => $this->profile->country->name,
                    ]
                    : null,
                'active_name' => $this->profile->active_name?->value,
                'status' => $this->profile->status?->value,
                'agency_name' => $this->profile->agency_name,
                'zone_coverage' => $this->profile->zone_coverage,
                'years_experience' => $this->profile->years_experience,
                'bio' => $this->profile->bio,
                'avatar' => $this->profile->avatarMedia === null ? null : new MediaResource($this->profile->avatarMedia),
                'tz' => $this->profile->tz,
            ]),
            'trust' => $this->whenLoaded('trustScore', fn (): ?array => $this->trustScore === null ? null : [
                'score' => (int) $this->trustScore->score,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
