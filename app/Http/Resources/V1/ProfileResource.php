<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Self-management view of the authenticated user's own profile. Surfaces every
 * editable field plus the user's own referral code and completion state — this
 * is intentionally NOT used cross-user (see UserResource for the embedded shape).
 *
 * @mixin Profile
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'username' => $this->username,
            'active_name' => $this->active_name?->value,
            'status' => $this->status?->value,
            'business_name' => $this->business_name,
            'business_mailing_address' => $this->business_mailing_address,
            'business_phone' => $this->business_phone,
            'business_phone_code' => $this->business_phone_code,
            'agency_name' => $this->agency_name,
            // Names for display; `zones` carries the references the picker needs (#167).
            'zone_coverage' => $this->zoneNames(),
            'zones' => $this->zones(),
            'zone_proposals' => $this->zone_proposals ?? [],
            'years_experience' => $this->years_experience,
            'bio' => $this->bio,
            /*
             * The uploaded avatar as media (#135), with its derivative urls,
             * exactly like a listing photo. It replaced an avatar_url column
             * that accepted any URL, which every viewer's browser then fetched.
             */
            'avatar' => $this->avatarMedia === null ? null : new MediaResource($this->avatarMedia),
            'tz' => $this->tz,
            'referral_code' => $this->referral_code,
            'is_complete' => $this->profile_completed_at !== null,
            'profile_completed_at' => $this->profile_completed_at,
            'country' => $this->whenLoaded('country', fn () => [
                'iso_code' => $this->country->iso_code,
                'name' => $this->country->name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
