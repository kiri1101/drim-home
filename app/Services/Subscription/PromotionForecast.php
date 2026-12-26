<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\MarketActivityStatus;
use App\Enums\PromotionStatus;
use App\Models\MarketActivity;
use App\Models\PlanEnd;
use App\Models\PromotionalCampaign;
use App\Models\UserGrant;
use App\Services\Listing\ListingQuotaService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PromotionForecast
{
    public function __construct(
        private PlanCoverageService $coverage,
        private ListingQuotaService $quota,
        private PromotionGroup $group,
    ) {}

    public function agentsCount(PromotionalCampaign $promotion): int
    {
        return $promotion->status() === PromotionStatus::SCHEDULED
            ? $this->group->agents($promotion->config ?? [])->count()
            : $promotion->grants()->count();
    }

    public function schedule(CarbonImmutable $startsAt, CarbonImmutable $endsAt, bool $stopped = false): array
    {
        $end = $this->coverage->ofPromotion('', $endsAt);
        $firstNotice = $stopped ? $end->lastDay() : $startsAt->setTimezone(config('subscription.timezone'))->startOfDay();
        $days = collect($this->coverage->reminderDays())
            ->filter(fn (int $days): bool => ! $stopped || $days < $this->coverage->graceDays())
            ->map(fn (int $days): string => $end->comesDownOn()->subDays($days)->max($firstNotice)->toDateString());

        return [
            'last_day' => $end->lastDay()->toDateString(),
            'reminders' => $days->when($stopped, fn ($dates) => $dates->push($firstNotice->toDateString()))->unique()->sort()->values()->all(),
            'online_until' => $end->onlineUntil()->toDateString(),
            'comes_down_on' => $end->comesDownOn()->toDateString(),
        ];
    }

    public function impact(PromotionalCampaign $promotion): ?array
    {
        if ($promotion->status() === PromotionStatus::SCHEDULED) {
            return null;
        }

        $endsAt = $promotion->ends_at->toImmutable();

        if ($this->coverage->ofPromotion('', $endsAt)->comesDownOn()->lessThanOrEqualTo($this->coverage->today())) {
            $ends = PlanEnd::query()->where('campaign_id', $promotion->id)->where('drafted_count', '>', 0);

            return ['done' => true, 'agents' => $ends->count(), 'listings' => (int) $ends->sum('drafted_count')];
        }

        return ['done' => false, ...$this->listingsAtRisk($promotion, $endsAt)];
    }

    public function ifStoppedNow(PromotionalCampaign $promotion): ?array
    {
        if ($promotion->status() !== PromotionStatus::RUNNING) {
            return null;
        }

        $now = CarbonImmutable::now();

        return [
            ...$this->schedule($promotion->starts_at->toImmutable(), $now, stopped: true),
            ...$this->listingsAtRisk($promotion, $now),
        ];
    }

    private function listingsAtRisk(PromotionalCampaign $promotion, CarbonImmutable $endsAt): array
    {
        $limit = $this->quota->freeLimit();

        if ($limit === null) {
            return ['agents' => 0, 'listings' => 0];
        }

        $perAgent = MarketActivity::query()
            ->select('user_id')
            ->selectRaw('COUNT(*) AS live')
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->whereIn('user_id', UserGrant::query()->select('user_id')->where('campaign_id', $promotion->id))
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > ?', [$limit]);

        $total = DB::query()
            ->fromSub($this->coverage->exceptAgentsCoveredAfter($endsAt, $promotion, $perAgent), 'agents')
            ->selectRaw('COUNT(*) AS agents, COALESCE(SUM(live - ?), 0) AS listings', [$limit])
            ->first();

        return ['agents' => (int) $total->agents, 'listings' => (int) $total->listings];
    }
}
