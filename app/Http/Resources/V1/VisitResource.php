<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\VisitStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VisitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isAgentView = $viewer !== null && $viewer->id === $this->agent_id;

        return [
            'id' => $this->uuid,
            'listing' => new MarketActivityResource($this->whenLoaded('marketActivity')),
            'renter' => $isAgentView
                ? $this->renterWithTrustSignals($request)
                : new PublicUserResource($this->whenLoaded('renter')),
            'agent' => new PublicUserResource($this->whenLoaded('agent')),
            'scheduled_at' => $this->scheduled_at,
            'visit_fee' => $this->visit_fee,
            'status' => $this->status,
            'renter_confirmed_at' => $this->renter_confirmed_at,
            'agent_confirmed_at' => $this->agent_confirmed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    private function renterWithTrustSignals(Request $request): ?array
    {
        $renter = $this->resource->renter;

        if ($renter === null) {
            return null;
        }

        $renter->loadMissing(['trustScore', 'latestVerification']);

        $completedVisits = $renter->completed_visits_count
            ?? $renter->visitsAsRenter()->where('status', VisitStatus::COMPLETED->value)->count();

        return array_merge(
            (new PublicUserResource($renter))->toArray($request),
            [
                'trust_score' => $renter->trustScore?->score,
                'completed_visits_count' => (int) $completedVisits,
                'no_show_count' => (int) ($renter->trustScore?->no_show_count ?? 0),
                'identity_verified' => $renter->isIdentityVerified(),
            ],
        );
    }
}
