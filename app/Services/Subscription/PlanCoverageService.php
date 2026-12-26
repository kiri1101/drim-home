<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\CampaignType;
use App\Enums\PlanAudience;
use App\Enums\PlanEndKind;
use App\Enums\SubscriptionStatus;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class PlanCoverageService
{
    public function current(User $agent): ?PlanCoverage
    {
        $coverage = $this->latest($agent, $this->oldestStillOnline());

        return $coverage?->comesDownAt()->isFuture() ? $coverage : null;
    }

    public function lapsed(User $agent): ?PlanCoverage
    {
        $inGrace = $this->latest($agent, CarbonImmutable::now()->subDays($this->graceDays()));

        return $inGrace === null ? $this->latest($agent) : null;
    }

    private function latest(User $agent, ?CarbonImmutable $since = null): ?PlanCoverage
    {
        $now = CarbonImmutable::now();
        $graceDays = $this->graceDays();

        $subscription = $agent->subscriptions()
            ->whereHas('plan', $this->paidAgentPlan(...))
            ->when($since, fn (Builder $query): Builder => $query->where('ends_at', '>', $since))
            ->where(fn (Builder $query): Builder => $query
                ->where('status', SubscriptionStatus::ACTIVE->value)
                ->orWhere('ends_at', '<=', $now))
            ->with('plan')
            ->orderByDesc('ends_at')
            ->orderByDesc('id')
            ->first();

        $grant = $agent->grants()
            ->whereHas('plan', $this->paidAgentPlan(...))
            ->when($since, fn (Builder $query): Builder => $query->where('expires_at', '>', $since))
            ->with(['plan', 'campaign'])
            ->orderByDesc('expires_at')
            ->orderByDesc('id')
            ->first();

        if ($subscription === null && $grant === null) {
            return null;
        }

        if ($grant === null || $subscription?->ends_at->greaterThanOrEqualTo($grant->expires_at)) {
            return $this->build(PlanEndKind::SUBSCRIPTION, $subscription->plan->name, $subscription->ends_at->toImmutable(), $graceDays);
        }

        $isPromotion = in_array($grant->campaign?->type, [CampaignType::PROMOTION, CampaignType::LAUNCH_PROMO], true);

        return $this->build(
            $isPromotion ? PlanEndKind::PROMOTION : PlanEndKind::OFFER,
            $isPromotion ? $grant->campaign->name : $grant->plan->name,
            $grant->expires_at->toImmutable(),
            $graceDays,
            $grant->campaign_id,
        );
    }

    public function ofPromotion(string $name, CarbonImmutable $endsAt): PlanCoverage
    {
        return $this->build(PlanEndKind::PROMOTION, $name, $endsAt, $this->graceDays());
    }

    public function exceptAgentsCoveredAfter(CarbonImmutable $moment, PromotionalCampaign $promotion, Builder $query): Builder
    {
        return $query
            ->whereNotIn('user_id', UserSubscription::query()->select('user_id')
                ->whereHas('plan', $this->paidAgentPlan(...))
                ->where('status', SubscriptionStatus::ACTIVE->value)
                ->where('ends_at', '>', $moment))
            ->whereNotIn('user_id', UserGrant::query()->select('user_id')
                ->whereHas('plan', $this->paidAgentPlan(...))
                ->where('expires_at', '>', $moment)
                ->where(fn (Builder $grant): Builder => $grant
                    ->whereNull('campaign_id')
                    ->orWhere('campaign_id', '<>', $promotion->id)));
    }

    public function agentsEndingWithin(int $days): Builder
    {
        $range = [$this->oldestStillOnline(), CarbonImmutable::now()->addDays($days + 1)];

        return User::query()->where(fn (Builder $query): Builder => $query
            ->whereIn('id', UserSubscription::query()->select('user_id')
                ->whereHas('plan', $this->paidAgentPlan(...))->whereBetween('ends_at', $range))
            ->orWhereIn('id', UserGrant::query()->select('user_id')
                ->whereHas('plan', $this->paidAgentPlan(...))->whereBetween('expires_at', $range)));
    }

    public function reminderDays(): array
    {
        return collect(explode(',', (string) config('subscription.reminder_days')))
            ->map(fn (string $days): int => (int) trim($days))
            ->filter(fn (int $days): bool => $days > 0)
            ->unique()->sort()->values()->all();
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('subscription.timezone'))->startOfDay();
    }

    private function paidAgentPlan(Builder $plan): void
    {
        $plan->where('audience', PlanAudience::AGENT->value)->where('tier_rank', '>', 0);
    }

    public function graceDays(): int
    {
        return (int) platform_setting('subscription.grace_days', 7);
    }

    private function oldestStillOnline(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays($this->graceDays() + 1);
    }

    private function build(PlanEndKind $kind, string $name, CarbonImmutable $endsAt, int $graceDays, ?int $campaignId = null): PlanCoverage
    {
        return new PlanCoverage($kind, $name, $endsAt, $graceDays, config('subscription.sweep_time'), config('subscription.timezone'), $campaignId);
    }
}
