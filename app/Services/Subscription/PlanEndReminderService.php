<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\PlanEndKind;
use App\Models\PlanEnd;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Notifications\PlanEndingNotification;
use App\Services\Listing\KeptListingsService;
use App\Services\Listing\ListingQuotaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

class PlanEndReminderService
{
    private const SCAN_CHUNK_SIZE = 200;

    public function __construct(
        private PlanCoverageService $coverage,
        private ListingQuotaService $quota,
        private KeptListingsService $kept,
    ) {}

    public function remindAll(): int
    {
        $days = $this->coverage->reminderDays();
        $limit = $this->quota->freeLimit();
        $sent = 0;

        if ($days === [] || $limit === null) {
            return $sent;
        }

        $this->coverage->agentsEndingWithin(max($days))
            ->with('profile')
            ->chunkById(self::SCAN_CHUNK_SIZE, function ($agents) use ($days, $limit, &$sent): void {
                foreach ($agents as $agent) {
                    try {
                        $sent += $this->remind($agent, $days, $limit) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $sent;
    }

    public function warnOfStop(User $agent, PromotionalCampaign $promotion): bool
    {
        $coverage = $agent->isSuspended() ? null : $this->coverage->current($agent);
        $limit = $this->quota->freeLimit();

        if ($limit === null || $coverage?->campaignId !== $promotion->id) {
            return false;
        }

        return $this->send($agent, $coverage, $limit, $this->coverage->graceDays());
    }

    private function remind(User $agent, array $days, int $limit): bool
    {
        $coverage = $agent->isSuspended() ? null : $this->coverage->current($agent);
        $daysLeft = $coverage?->daysLeft() ?? 0;
        $due = collect($days)->first(fn (int $day): bool => $day >= $daysLeft);

        if ($coverage === null || $daysLeft < 1 || $due === null) {
            return false;
        }

        $wasStopped = $coverage->kind === PlanEndKind::PROMOTION && $coverage->hasEnded();

        return $this->send($agent, $coverage, $limit, $wasStopped ? min($due, $this->coverage->graceDays()) : $due);
    }

    private function send(User $agent, PlanCoverage $coverage, int $limit, int $due): bool
    {
        $live = $this->quota->activeListingCount($agent);

        return DB::transaction(function () use ($agent, $coverage, $limit, $due, $live): bool {
            $end = PlanEnd::query()->updateOrCreate(
                ['user_id' => $agent->id, 'comes_down_on' => $coverage->comesDownOn()->toDateString()],
                ['kind' => $coverage->kind, 'name' => $coverage->name, 'campaign_id' => $coverage->campaignId],
            );

            $claimed = PlanEnd::query()->whereKey($end->id)
                ->where(fn (Builder $query): Builder => $query
                    ->whereNull('reminded_days')
                    ->when($live > $limit, fn (Builder $q): Builder => $q->orWhere('reminded_days', '>', $due)))
                ->update(['reminded_days' => $due]);

            if ($claimed === 0) {
                return false;
            }

            $agent->notify(new PlanEndingNotification(
                kind: $coverage->kind,
                name: $coverage->name,
                lastDay: $coverage->lastDay()->toDateString(),
                onlineUntil: $coverage->onlineUntil()->toDateString(),
                hasEnded: $coverage->hasEnded(),
                daysLeft: $coverage->daysLeft(),
                live: $live,
                limit: $limit,
                chosen: $this->kept->chosenCount($agent),
                keptTitles: $this->kept->titlesKept($agent, $limit)->all(),
            ));

            return true;
        });
    }
}
