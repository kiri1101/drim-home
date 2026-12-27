<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IdentityVerificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'user' => new PublicUserResource($this->whenLoaded('user')),
            'document_type' => [
                'value' => $this->document_type->value,
                'label' => $this->document_type->label(),
            ],
            'status' => [
                'value' => $this->status->value,
                'label' => $this->status->label(),
            ],
            'rejection_reason' => $this->when($this->status === VerificationStatus::REJECTED, $this->rejection_reason),

            'agent_details' => $this->when(
                $request->user()?->actsAsAdmin()
                    && $this->resource->user?->hasRole(UserRole::Agent->value),
                fn (): array => [
                    'agency_name' => $this->resource->user->profile?->agency_name,
                    'zone_coverage' => $this->resource->user->profile?->zoneNames(),
                    'zone_proposals' => $this->resource->user->profile?->zone_proposals ?? [],
                    'years_experience' => $this->resource->user->profile?->years_experience,
                    'business_phone' => $this->resource->user->profile?->business_phone,
                    'business_mailing_address' => $this->resource->user->profile?->business_mailing_address,
                    'publishing_enabled_at' => $this->resource->user->profile?->publishing_enabled_at,
                ],
            ),
            'reviewer' => new PublicUserResource($this->whenLoaded('reviewer')),
            'reviewed_at' => $this->reviewed_at,
            'documents_erased' => $this->selfie_path === null,
            'attempt_number' => $this->attempt_number,
            'cooldown_until' => $this->when($this->cooldown_until?->isFuture(), $this->cooldown_until),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
