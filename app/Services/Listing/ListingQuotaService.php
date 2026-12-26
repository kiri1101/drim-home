<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\EnforcedFeature;
use App\Enums\MarketActivityStatus;
use App\Enums\PlanAudience;
use App\Exceptions\BusinessRuleException;
use App\Models\Plan;
use App\Models\PlanEnd;
use App\Models\User;
use App\Notifications\ListingsUnpublishedNotification;
use App\Services\Media\MediaVisibilityService;
use App\Services\Subscription\FeatureGateService;
use App\Services\Subscription\PlanCoverage;
use App\Services\Subscription\PlanCoverageService;
use Illuminate\Support\Facades\DB;
use Throwable;

class ListingQuotaService
{
    private const FEATURE = EnforcedFeature::MAX_ACTIVE_LISTINGS->value;

    private const UNLIMITED = -1;

    private const SWEEP_CHUNK_SIZE = 200;

    public function __construct(
        private FeatureGateService $featureGate,
        private ListingTakedownService $takedown,
        private MediaVisibilityService $mediaVisibility,
        private PlanCoverageService $coverage,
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

    public function freeLimit(): ?int
    {
        return $this->limitOf($this->freePlan());
    }

    public function limitOf(?Plan $plan): ?int
    {
        $limit = $this->limitFromPlan($plan);

        return $limit === self::UNLIMITED ? null : $limit;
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
        $failed = [];

        User::query()
            ->whereHas('marketActivities', fn ($q) => $q->where('status', MarketActivityStatus::ACTIVE->value))
            ->with('profile')
            ->chunkById(self::SWEEP_CHUNK_SIZE, function ($agents) use (&$swept, &$failed): void {
                foreach ($agents as $agent) {
                    try {
                        $swept += $this->isOverLimit($agent) && $this->sweepAgent($agent) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                        $failed[] = $agent->id;
                    }
                }

                $this->featureGate->flush();
            });

        PlanEnd::query()
            ->whereNull('closed_at')
            ->where('comes_down_on', '<=', $this->coverage->today()->toDateString())
            ->whereNotIn('user_id', $failed)
            ->update(['closed_at' => now()]);

        return $swept;
    }

    private function isOverLimit(User $agent): bool
    {
        $limit = $this->publicLimitFor($agent);

        return $limit !== null && $this->activeListingCount($agent) > $limit;
    }

    private function sweepAgent(User $agent): bool
    {
        return DB::transaction(function () use ($agent): bool {
            User::query()->whereKey($agent->id)->lockForUpdate()->first();
            $this->featureGate->flush();

            $lapsed = $this->coverage->lapsed($agent);

            if (! $this->isOverLimit($agent) || $lapsed?->comesDownOn()->greaterThan($this->coverage->today())) {
                return false;
            }

            $limit = $this->limitFor($agent);
            $drafted = count($this->takedown->returnExtraListingsToDraft($agent, $limit));

            if ($drafted === 0) {
                return false;
            }

            $this->mediaVisibility->syncForAgent($agent->id);

            $end = $this->endBehind($agent, $lapsed);
            $end?->fill(['kept_count' => $limit, 'drafted_count' => $drafted, 'closed_at' => now()])->save();
            PlanEnd::query()->where('user_id', $agent->id)->whereNull('closed_at')->update(['closed_at' => now()]);

            $agent->notify(new ListingsUnpublishedNotification($drafted, $limit, $end?->kind, $end?->name));

            return true;
        });
    }

    private function endBehind(User $agent, ?PlanCoverage $lapsed): ?PlanEnd
    {
        $oldest = $this->coverage->today()->subDays((int) config('subscription.end_notice_days'));

        if ($lapsed === null || $lapsed->comesDownOn()->lessThan($oldest)) {
            return null;
        }

        $end = PlanEnd::query()->firstOrNew([
            'user_id' => $agent->id,
            'comes_down_on' => $lapsed->comesDownOn()->toDateString(),
        ]);

        return $end->closed_at === null
            ? $end->fill(['kind' => $lapsed->kind, 'name' => $lapsed->name, 'campaign_id' => $lapsed->campaignId])
            : null;
    }

    public function listingsAtRiskOnLapse(User $agent): int
    {
        $freeLimit = $this->freeLimit();

        return $freeLimit === null ? 0 : max(0, $this->activeListingCount($agent) - $freeLimit);
    }

    private function freePlan(): ?Plan
    {
        return Plan::query()
            ->where('audience', PlanAudience::AGENT->value)
            ->where('tier_rank', 0)
            ->first();
    }
}
