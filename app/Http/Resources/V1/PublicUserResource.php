<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicUserResource extends JsonResource
{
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
                'zone_coverage' => $this->profile->zoneNames(),
                'years_experience' => $this->profile->years_experience,
                'bio' => $this->profile->bio,
                'avatar' => $this->profile->avatarMedia === null ? null : new MediaResource($this->profile->avatarMedia),
                'tz' => $this->profile->tz,
            ]),
            'trust' => $this->whenLoaded('trustScore', fn (): ?array => $this->trustScore === null ? null : [
                'score' => $this->trustScore->score,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
