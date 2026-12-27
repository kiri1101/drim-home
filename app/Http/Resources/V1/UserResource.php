<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\PublishingStatus;
use App\Enums\UserRole;
use App\Services\Agreement\AgreementService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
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
            'has_password' => $this->password !== null,
            'pending_email' => $this->pending_email,
            'agreements_needed' => app(AgreementService::class)->neededFrom($this->resource),
            'publishing' => $this->publishing(),
            'zones' => $this->isAgent() ? ($this->profile?->zones() ?? []) : null,
            'zone_proposals' => $this->isAgent() ? ($this->profile?->zone_proposals ?? []) : null,
        ];
    }

    private function isAgent(): bool
    {
        return $this->resource->hasRole(UserRole::Agent->value);
    }

    private function publishing(): ?array
    {
        $status = $this->resource->publishingStatus();

        if ($status === null) {
            return null;
        }

        return [
            'enabled' => $status === PublishingStatus::ENABLED,
            'enabled_at' => $this->profile?->publishing_enabled_at,
            'status' => $status->value,
        ];
    }
}
