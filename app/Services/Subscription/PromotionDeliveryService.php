<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\GrantSource;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use App\Notifications\PromotionStartedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
        $agents = DB::transaction(function () use ($promotion): Collection {
            $current = PromotionalCampaign::query()->whereKey($promotion->id)->lock('for no key update')->first();

            return $current?->isLive() ? $this->give($current) : new Collection;
        });

        $this->featureGate->flush();
        $agents->each(fn (User $agent) => $this->safely(fn () => $this->announce($promotion, $agent)));

        return $agents->count() === $this->batchSize();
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

    private function give(PromotionalCampaign $promotion): Collection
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

        return $agents;
    }

    private function announce(PromotionalCampaign $promotion, User $agent): void
    {
        if ($this->coverage->current($agent)?->campaignId === $promotion->id) {
            $agent->notify(new PromotionStartedNotification($promotion));
        }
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
        return (int) config('subscription.promotion_batch');
    }
}
