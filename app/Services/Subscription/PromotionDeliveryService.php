<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\GrantSource;
use App\Enums\PlanAudience;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use App\Notifications\PromotionStartedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PromotionDeliveryService
{
    public function __construct(
        private PromotionGroup $group,
        private PlanCoverageService $coverage,
        private PlanEndReminderService $reminders,
        private FeatureGateService $featureGate,
    ) {}

    public function giveNextBatch(PromotionalCampaign $promotion): bool
    {
        $given = DB::transaction(function () use ($promotion): int {
            $current = PromotionalCampaign::query()->whereKey($promotion->id)->lock('for no key update')->first();

            return $current?->isLive() ? $this->give($current) : 0;
        });

        $this->featureGate->flush();
        $announced = $this->announceNextBatch($promotion);

        return max($given, $announced) === $this->batchSize();
    }

    public function warnNextBatch(PromotionalCampaign $promotion, int $afterUserId): ?int
    {
        $agents = User::query()
            ->whereIn('id', $promotion->grants()->select('user_id'))
            ->where('id', '>', $afterUserId)
            ->with('profile')
            ->orderBy('id')
            ->limit($this->batchSize())
            ->get();

        $agents->each(fn (User $agent) => $this->safely(fn () => $this->reminders->warnOfStop($agent, $promotion)));

        return $agents->count() === $this->batchSize() ? $agents->last()->id : null;
    }

    private function give(PromotionalCampaign $promotion): int
    {
        $agents = $this->group->agents($promotion->config ?? [])
            ->whereDoesntHave('grants', fn (Builder $grant): Builder => $grant->withTrashed()->where('campaign_id', $promotion->id))
            ->orderBy('id')
            ->limit($this->batchSize())
            ->get();

        UserGrant::query()->insert($agents->map(fn (User $agent): array => [
            'uuid' => Str::uuid()->toString(),
            'user_id' => $agent->id,
            'plan_id' => $promotion->plan_id,
            'campaign_id' => $promotion->id,
            'source' => GrantSource::PROMOTION->value,
            'granted_at' => now(),
            'expires_at' => $promotion->ends_at,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());

        return $agents->count();
    }

    private function announceNextBatch(PromotionalCampaign $promotion): int
    {
        return $promotion->grants()
            ->whereNull('announced_at')
            ->with('user')
            ->orderBy('id')
            ->limit($this->batchSize())
            ->get()
            ->filter(fn (UserGrant $grant): bool => $this->announce($promotion, $grant))
            ->count();
    }

    private function announce(PromotionalCampaign $promotion, UserGrant $grant): bool
    {
        $unannounced = UserGrant::query()->whereKey($grant->id);

        if ($unannounced->clone()->whereNull('announced_at')->update(['announced_at' => now()]) === 0) {
            return false;
        }

        try {
            if ($this->changesSomethingFor($grant->user, $promotion)) {
                $grant->user->notify(new PromotionStartedNotification($promotion));
            }
        } catch (Throwable $e) {
            $unannounced->update(['announced_at' => null]);
            report($e);

            return false;
        }

        return true;
    }

    private function changesSomethingFor(User $agent, PromotionalCampaign $promotion): bool
    {
        $isPaying = $this->featureGate->paidPlan($agent, PlanAudience::AGENT)?->tier_rank > 0;

        return ! $isPaying && $this->coverage->current($agent)?->campaignId === $promotion->id;
    }

    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function batchSize(): int
    {
        return max(1, (int) config('subscription.promotion_batch'));
    }
}
