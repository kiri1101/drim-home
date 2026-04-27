<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API resource for User model.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'phone_code' => $this->phone_code,
            'email_verified_at' => $this->email_verified_at,
            'phone_verified_at' => $this->phone_verified_at,
            'social_provider' => $this->social_provider?->value,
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
                'avatar_url' => $this->profile->avatar_url,
                'tz' => $this->profile->tz,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
