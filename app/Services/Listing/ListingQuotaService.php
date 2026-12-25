<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\EnforcedFeature;
use App\Enums\MarketActivityStatus;
use App\Enums\PlanAudience;
use App\Exceptions\BusinessRuleException;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\ListingsUnpublishedNotification;
use App\Services\Media\MediaVisibilityService;
use App\Services\Subscription\FeatureGateService;
use Illuminate\Support\Facades\DB;

class ListingQuotaService
{
    private const FEATURE = EnforcedFeature::MAX_ACTIVE_LISTINGS->value;

    private const UNLIMITED = -1;

    private const SWEEP_CHUNK_SIZE = 200;

    public function __construct(
        private FeatureGateService $featureGate,
        private ListingTakedownService $takedown,
        private MediaVisibilityService $mediaVisibility,
    ) {}

    public function assertCanPublish(User $agent): void
    {
        $limit = $this->limitFor($agent);

        if ($limit === self::UNLIMITED) {
            return;
        }

        $active = $this->activeListingCount($agent);

        if ($active >= $limit) {
            throw new BusinessRuleException(
                "Your plan allows {$limit} active listings and you have {$active}. Archive one, or upgrade your plan.",
                'LISTING_QUOTA_REACHED',
                ['limit' => $limit, 'active' => $active],
            );
        }
    }

    public function publicLimitFor(User $agent): ?int
    {
        $limit = $this->limitFor($agent);

        return $limit === self::UNLIMITED ? null : $limit;
    }

    public function limitFor(User $agent): int
    {
        return $this->limitFromPlan(
            $this->featureGate->effectivePlan($agent, PlanAudience::AGENT) ?? $this->freePlan(),
        );
    }

    private function freePlanLimit(): int
    {
        return $this->limitFromPlan($this->freePlan());
    }

    private function limitFromPlan(?Plan $plan): int
    {
        if ($plan === null) {
            return 0;
        }

        $value = $plan->features()
            ->where('slug', self::FEATURE)
            ->first()?->pivot?->value;

        if ($value === null) {
            return 0;
        }

        $decoded = json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);

        return is_numeric($decoded) ? (int) $decoded : 0;
    }

    public function activeListingCount(User $agent): int
    {
        return $agent->marketActivities()
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->count();
    }

    public function sweepOverLimitAgents(): int
    {
        $swept = 0;

        User::query()
            ->whereHas('marketActivities', fn ($q) => $q->where('status', MarketActivityStatus::ACTIVE->value))
            ->with('profile')
            ->chunkById(self::SWEEP_CHUNK_SIZE, function ($agents) use (&$swept): void {
                foreach ($agents as $agent) {
                    $swept += $this->sweepAgent($agent) ? 1 : 0;
                }

                $this->featureGate->flush();
            });

        return $swept;
    }

    private function sweepAgent(User $agent): bool
    {
        $limit = $this->limitFor($agent);

        if ($limit === self::UNLIMITED) {
            return false;
        }

        if ($this->activeListingCount($agent) <= $limit) {
            return false;
        }

        $uuids = DB::transaction(function () use ($agent): array {
            $uuids = $this->takedown->returnLiveListingsToDraft($agent);
            $this->mediaVisibility->syncForAgent($agent->id);

            return $uuids;
        });

        if ($uuids === []) {
            return false;
        }

        $agent->notify(new ListingsUnpublishedNotification(count($uuids), $limit));

        return true;
    }

    public function listingsAtRiskOnLapse(User $agent): int
    {
        $freeLimit = $this->freePlanLimit();

        if ($freeLimit === self::UNLIMITED) {
            return 0;
        }

        $active = $this->activeListingCount($agent);

        return $active > $freeLimit ? $active : 0;
    }

    private function freePlan(): ?Plan
    {
        return Plan::query()
            ->where('audience', PlanAudience::AGENT->value)
            ->where('tier_rank', 0)
            ->first();
    }
}
