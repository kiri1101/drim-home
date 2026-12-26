<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\CampaignType;
use App\Enums\PlanAudience;
use App\Enums\PlanEndKind;
use App\Enums\SubscriptionStatus;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class PlanCoverageService
{
    public function current(User $agent): ?PlanCoverage
    {
        return $this->latest($agent, CarbonImmutable::now()->subDays($this->graceDays()));
    }

    public function lapsed(User $agent): ?PlanCoverage
    {
        return $this->current($agent) === null ? $this->latest($agent) : null;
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
            ->first();

        $grant = $agent->grants()
            ->whereHas('plan', $this->paidAgentPlan(...))
            ->when($since, fn (Builder $query): Builder => $query->where('expires_at', '>', $since))
            ->with(['plan', 'campaign'])
            ->orderByDesc('expires_at')
            ->first();

        if ($subscription === null && $grant === null) {
            return null;
        }

        if ($grant === null || $subscription?->ends_at->greaterThanOrEqualTo($grant->expires_at)) {
            return $this->build(PlanEndKind::SUBSCRIPTION, $subscription->plan->name, $subscription->ends_at->toImmutable(), $graceDays);
        }

        $isPromotion = $grant->campaign?->type === CampaignType::LAUNCH_PROMO;

        return $this->build(
            $isPromotion ? PlanEndKind::PROMOTION : PlanEndKind::OFFER,
            $isPromotion ? $grant->campaign->name : $grant->plan->name,
            $grant->expires_at->toImmutable(),
            $graceDays,
        );
    }

    public function agentsEndingWithin(int $days): Builder
    {
        $range = [CarbonImmutable::now()->subDays($this->graceDays()), CarbonImmutable::now()->addDays($days + 1)];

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

    private function graceDays(): int
    {
        return (int) platform_setting('subscription.grace_days', 7);
    }

    private function build(PlanEndKind $kind, string $name, CarbonImmutable $endsAt, int $graceDays): PlanCoverage
    {
        return new PlanCoverage($kind, $name, $endsAt, $graceDays, config('subscription.sweep_time'), config('subscription.timezone'));
    }
}
