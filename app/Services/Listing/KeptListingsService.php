<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MarketActivityStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\PlanEnd;
use App\Models\Property;
use App\Models\User;
use App\Services\Subscription\PlanCoverageService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class KeptListingsService
{
    public function __construct(
        private ListingQuotaService $quota,
        private LiveListingRanking $ranking,
        private PlanCoverageService $coverage,
    ) {}

    public function choose(User $agent, array $uuids): void
    {
        $limit = $this->quota->freeLimit();

        if ($limit !== null && count($uuids) > $limit) {
            throw new BusinessRuleException("You can keep {$limit} listings online.", 'KEEP_LIMIT_REACHED', ['limit' => $limit]);
        }

        DB::transaction(function () use ($agent, $uuids): void {
            User::query()->whereKey($agent->id)->lockForUpdate()->first();
            Property::lockAllOwnedBy($agent->id);

            $chosen = $agent->marketActivities()
                ->where('status', MarketActivityStatus::ACTIVE->value)
                ->whereIn('uuid', $uuids)
                ->pluck('id');

            if ($chosen->count() !== count($uuids)) {
                throw new BusinessRuleException('Choose among your listings that are online.', 'LISTING_NOT_LIVE');
            }

            $agent->marketActivities()->toBase()->whereNotNull('kept_at')->update(['kept_at' => null]);
            $agent->marketActivities()->toBase()->whereIn('id', $chosen)->update(['kept_at' => now()]);
        });
    }

    public function titlesKept(User $agent, int $limit): Collection
    {
        return $this->ranking->bestFirst($agent)->with('property')->limit($limit)->get()->pluck('property.title');
    }

    public function chosenCount(User $agent): int
    {
        return $agent->marketActivities()
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->whereNotNull('kept_at')
            ->count();
    }

    public function planEnd(User $agent): ?array
    {
        $coverage = $this->coverage->current($agent);
        $limit = $this->quota->freeLimit();

        if ($coverage === null || $limit === null) {
            return null;
        }

        return [
            'kind' => $coverage->kind->value,
            'name' => $coverage->name,
            'last_day' => $coverage->lastDay()->toDateString(),
            'online_until' => $coverage->onlineUntil()->toDateString(),
            'comes_down_on' => $coverage->comesDownOn()->toDateString(),
            'has_ended' => $coverage->hasEnded(),
            'is_near' => $coverage->daysLeft() <= max([0, ...$this->coverage->reminderDays()]),
            'keep_limit' => $limit,
            'kept_count' => $this->chosenCount($agent),
        ];
    }

    public function lastPlanEnd(User $agent): ?array
    {
        if ($this->coverage->current($agent) !== null) {
            return null;
        }

        $end = PlanEnd::query()
            ->where('user_id', $agent->id)
            ->where('drafted_count', '>', 0)
            ->where('closed_at', '>', now()->subDays((int) config('subscription.end_notice_days')))
            ->latest('comes_down_on')
            ->first();

        return $end === null ? null : [
            'kind' => $end->kind->value,
            'name' => $end->name,
            'came_down_on' => $end->comes_down_on->toDateString(),
            'kept_count' => $end->kept_count,
            'drafted_count' => $end->drafted_count,
        ];
    }
}
