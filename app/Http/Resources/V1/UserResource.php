<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full self view of a User — the slim public shape plus contact PII (email,
 * phone, verification timestamps, social provider). Only used on the self
 * endpoints (`/auth/me`, `/auth/login`, `/auth/register`, social callback,
 * `/user`). For any cross-user or public embed use PublicUserResource; for the
 * admin detail view use AdminUserResource.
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
            ...(new PublicUserResource($this->resource))->toArray($request),
            'email' => $this->email,
            'phone' => $this->phone,
            'phone_code' => $this->phone_code,
            'email_verified_at' => $this->email_verified_at,
            'phone_verified_at' => $this->phone_verified_at,
            'social_provider' => $this->social_provider?->value,
        ];
    }
}
