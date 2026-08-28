<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\PaymentStatus;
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

/**
 * Builds the admin dashboard overview snapshot. Plain live aggregate queries —
 * exact and simple at launch volume; caching can be layered later without
 * changing the contract.
 */
class AdminMetricsService
{
    /**
     * @return array<string, mixed>
     */
    public function overview(): array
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

    /**
     * @return array<string, mixed>
     */
    private function users(Carbon $now): array
    {
        return [
            'total' => User::query()->count(),
            'by_role' => Role::query()->withCount('users')->get()->pluck('users_count', 'name'),
            'suspended' => User::query()
                ->whereHas('profile', fn ($query) => $query->where('status', ProfileStatus::SUSPENDED->value))
                ->count(),
            'new_last_7_days' => User::query()->where('created_at', '>=', $now->copy()->subDays(7))->count(),
            'new_last_30_days' => User::query()->where('created_at', '>=', $now->copy()->subDays(30))->count(),
        ];
    }

    /**
     * Moderation backlogs that need an admin's attention.
     *
     * @return array<string, int>
     */
    private function queues(): array
    {
        return [
            'pending_verifications' => IdentityVerification::query()->where('status', VerificationStatus::PENDING->value)->count(),
            'pending_reports' => Report::query()->where('status', ReportStatus::PENDING->value)->count(),
            'disputed_visits' => Visit::query()->where('status', VisitStatus::DISPUTED->value)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptions(Carbon $now): array
    {
        /*
         * Both guards, deliberately (audit #51 / QUAL-9). `subscriptions:expire-lapsed`
         * keeps `status` honest, but it runs once a day — so between a subscription
         * lapsing and the next 03:00 sweep, a status-only filter would still count it
         * as active. The `ends_at` guard makes the number correct at every moment,
         * independent of whether a scheduled job has run, which is what a metric
         * someone makes decisions from has to be.
         */
        $active = UserSubscription::query()
            ->where('status', SubscriptionStatus::ACTIVE->value)
            ->where('ends_at', '>', $now);

        return [
            'active' => (clone $active)->count(),
            'by_audience' => (clone $active)
                ->join('plans', 'plans.id', '=', 'user_subscriptions.plan_id')
                ->selectRaw('plans.audience, COUNT(*) as total')
                ->groupBy('plans.audience')
                ->pluck('total', 'audience'),
            'expiring_within_7_days' => (clone $active)
                ->whereBetween('ends_at', [$now, $now->copy()->addDays(7)])
                ->count(),
        ];
    }

    /**
     * Completed-payment revenue per currency, all-time and last 30 days.
     *
     * @return array<int, array{currency: string, all_time: float, last_30_days: float}>
     */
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
