<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\VisitStatus;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Visit
 */
class VisitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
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

    /**
     * Agent-facing renter payload — adds trust signals on top of the base
     * PublicUserResource shape so agents can evaluate incoming visit requests now
     * that escrow no longer pre-screens.
     *
     * A renter viewing their own visit gets the base shape, which still carries
     * `trust` (their own score) because the visit endpoints eager-load
     * `trustScore`. That is deliberate: the score is already public through
     * GET /trust-scores/{user}. The agent-only additions are
     * `completed_visits_count`, `no_show_count`, `identity_verified` and the flat
     * `trust_score`.
     *
     * Counts assume the controller eager-loaded via
     * VisitService::renterWithTrustSignalsEagerLoader(). The fallback queries
     * keep tests/ad-hoc serializations working at the cost of an extra round
     * trip; production paths should always be pre-loaded.
     *
     * @return array<string, mixed>|null
     */
    private function renterWithTrustSignals(Request $request): ?array
    {
        /** @var User|null $renter */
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
