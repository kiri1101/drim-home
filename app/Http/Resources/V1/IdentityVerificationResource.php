<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Models\IdentityVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IdentityVerification
 */
class IdentityVerificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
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

            /*
             * Business details for the reviewer, admin-only. An agent's approval is
             * a judgement about a business, not just a face against a document, so
             * the reviewer needs what the agent declared at signup in the same view
             * as the ID images. Absent for renters, who declare none of it.
             */
            'agent_details' => $this->when(
                $request->user()?->hasRole(UserRole::Admin->value)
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
            'attempt_number' => $this->attempt_number,
            'cooldown_until' => $this->when($this->cooldown_until?->isFuture(), $this->cooldown_until),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
