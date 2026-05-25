<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\MarketActivity;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Report
 */
class ReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isAdmin = $viewer?->hasRole('admin') ?? false;

        return [
            'id' => $this->uuid,
            'reporter' => new PublicUserResource($this->whenLoaded('reporter')),
            'target' => $this->serializeTarget(),
            'reason' => [
                'value' => $this->reason->value,
                'label' => $this->reason->label(),
            ],
            'details' => $this->details,
            'status' => [
                'value' => $this->status->value,
                'label' => $this->status->label(),
            ],
            // Resolution metadata is admin-only — exposing reviewer identity
            // to the reporter would invite retaliation against moderators.
            'reviewer' => $this->when($isAdmin, fn () => new PublicUserResource($this->whenLoaded('reviewer'))),
            'reviewed_at' => $this->when($isAdmin, fn () => $this->reviewed_at),
            'resolution_notes' => $this->when($isAdmin, fn () => $this->resolution_notes),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * @return array{type: string, id: string|int|null}
     */
    private function serializeTarget(): array
    {
        $type = match ($this->reportable_type) {
            User::class => 'user',
            MarketActivity::class => 'listing',
            default => $this->reportable_type,
        };

        // Surface the target's uuid when the relation has been eager-loaded,
        // falling back to the raw id to keep the contract stable.
        $reportable = $this->whenLoaded('reportable');
        $id = $reportable instanceof User || $reportable instanceof MarketActivity
            ? $reportable->uuid
            : $this->reportable_id;

        return [
            'type' => $type,
            'id' => $id,
        ];
    }
}
