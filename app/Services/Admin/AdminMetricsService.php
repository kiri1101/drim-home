<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\PaymentStatus;
use App\Enums\PlanAudience;
use App\Enums\ProfileStatus;
use App\Enums\ReportStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\VerificationStatus;
use App\Enums\VisitStatus;
use App\Models\IdentityVerification;
use App\Models\PaymentTransaction;
use App\Models\Report;
use App\Models\Role;
use App\Models\User;
use App\Models\UserGrant;
use App\Models\UserSubscription;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class AdminMetricsService
{
    public const CACHE_KEY = 'admin.metrics.overview';

    public const CACHE_TTL_SECONDS = 60;

    public function overview(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->snapshot(),
        );
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function snapshot(): array
    {
        $now = Carbon::now();

        return [
            'users' => $this->users($now),
            'queues' => $this->queues(),
            'subscriptions' => $this->subscriptions($now),
            'grants' => [
                'active' => UserGrant::query()->where('expires_at', '>', $now)->count(),
            ],
            'revenue' => $this->revenue($now),
            'generated_at' => $now->toIso8601String(),
        ];
    }

    private function users(Carbon $now): array
    {
        return [
            'total' => User::query()->count(),
            'by_role' => Role::query()->withCount('users')->get()->pluck('users_count', 'name')->all(),
            'suspended' => User::query()
                ->whereHas('profile', fn ($query) => $query->where('status', ProfileStatus::SUSPENDED->value))
                ->count(),
            'new_last_7_days' => User::query()->where('created_at', '>=', $now->copy()->subDays(7))->count(),
            'new_last_30_days' => User::query()->where('created_at', '>=', $now->copy()->subDays(30))->count(),
        ];
    }

    private function queues(): array
    {
        return [
            'pending_verifications' => IdentityVerification::query()->where('status', VerificationStatus::PENDING->value)->count(),
            'pending_reports' => Report::query()->where('status', ReportStatus::PENDING->value)->count(),
            'disputed_visits' => Visit::query()->where('status', VisitStatus::DISPUTED->value)->count(),
        ];
    }

    private function subscriptions(Carbon $now): array
    {
        $active = UserSubscription::query()
            ->where('status', SubscriptionStatus::ACTIVE->value)
            ->where('ends_at', '>', $now);

        return [
            'active' => (clone $active)->count(),
            'by_audience' => array_merge(
                array_fill_keys(array_column(PlanAudience::cases(), 'value'), 0),
                (clone $active)
                    ->join('plans', 'plans.id', '=', 'user_subscriptions.plan_id')
                    ->selectRaw('plans.audience, COUNT(*) as total')
                    ->groupBy('plans.audience')
                    ->pluck('total', 'audience')
                    ->map(fn ($total): int => (int) $total)
                    ->all(),
            ),
            'expiring_within_7_days' => (clone $active)
                ->whereBetween('ends_at', [$now, $now->copy()->addDays(7)])
                ->count(),
        ];
    }

    private function revenue(Carbon $now): array
    {
        return PaymentTransaction::query()
            ->where('status', PaymentStatus::COMPLETED->value)
            ->join('currencies', 'currencies.id', '=', 'payment_transactions.currency_id')
            ->groupBy('currencies.iso_code')
            ->selectRaw('currencies.iso_code as currency')
            ->selectRaw('SUM(amount) as all_time')
            ->selectRaw('SUM(CASE WHEN payment_transactions.created_at >= ? THEN amount ELSE 0 END) as last_30_days', [$now->copy()->subDays(30)])
            ->get()
            ->map(fn ($row) => [
                'currency' => $row->currency,
                'all_time' => (float) $row->all_time,
                'last_30_days' => (float) $row->last_30_days,
            ])
            ->all();
    }
}
