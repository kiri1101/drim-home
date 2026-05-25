<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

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
            'reviewer' => new PublicUserResource($this->whenLoaded('reviewer')),
            'reviewed_at' => $this->reviewed_at,
            'attempt_number' => $this->attempt_number,
            'cooldown_until' => $this->when($this->cooldown_until?->isFuture(), $this->cooldown_until),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
