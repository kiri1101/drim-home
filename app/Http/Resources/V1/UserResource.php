<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API resource for User model.
 *
 * @mixin \App\Models\User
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
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'phone_code' => $this->phone_code,
            'email_verified_at' => $this->email_verified_at,
            'phone_verified_at' => $this->phone_verified_at,
            'social_provider' => $this->social_provider,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),
            'wallet' => $this->whenLoaded('wallet', fn () => [
                'balance' => $this->wallet->balance,
                'currency' => $this->wallet->currency,
            ]),
            'profile' => $this->whenLoaded('profile'),
            'created_at' => $this->created_at,
        ];
    }
}
