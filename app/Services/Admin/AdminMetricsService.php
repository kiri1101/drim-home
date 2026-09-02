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

/**
 * Builds the admin dashboard overview snapshot.
 *
 * A dozen COUNT/aggregate queries across the four fastest-growing tables, so
 * the whole snapshot is cached for a minute rather than recomputed per hit
 * (#33). Two of those aggregates also gained indexes in the same change; the
 * cache keeps the rebuild rare, the indexes keep it cheap when it happens.
 *
 * **`generated_at` is inside the cached payload on purpose.** It records when
 * the snapshot was taken, not when it was served, so a dashboard reading it
 * shows its true age instead of claiming to be live.
 *
 * **No write-path invalidation, deliberately.** The tempting case is an admin
 * clearing a moderation queue and seeing the count lag, but every queue has a
 * live endpoint of its own (`GET /admin/verifications`, `GET /admin/reports`,
 * the disputes list) and that is where the work is actually done. Scattering
 * `Cache::forget()` across a dozen unrelated services to keep a landing-page
 * tile a minute fresher would rot the first time someone adds a thirteenth.
 * {@see flush()} exists for tests and for an explicit operator bust.
 *
 * ⚠️ **The snapshot must contain only scalars and arrays — no objects.**
 * `config/cache.php` sets `serializable_classes => false`, so the `database`
 * store used in production refuses to unserialize any class and hands back
 * `__PHP_Incomplete_Class`. The test suite runs the `array` store, which does
 * not serialize at all, so nothing else would catch an object slipping in.
 * That is why the two grouped counts below end in `->all()`.
 */
class AdminMetricsService
{
    public const CACHE_KEY = 'admin.metrics.overview';

    /**
     * Short enough that the dashboard still feels live, long enough that a
     * refreshing admin does not re-run the aggregates.
     */
    public const CACHE_TTL_SECONDS = 60;

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->snapshot(),
        );
    }

    /**
     * Drop the cached snapshot so the next read recomputes.
     */
    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * The live aggregates, run only on a cache miss.
     *
     * @return array<string, mixed>
     */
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

    /**
     * @return array<string, mixed>
     */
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
            /*
             * Every audience is present with an explicit zero rather than
             * omitted. Two reasons: the client never has to read an absent key
             * as a zero, and an empty PHP array JSON-encodes as `[]` where a
             * populated one encodes as `{}` — so the seeded keys are what stop
             * the JSON type flipping under the frontend when nobody is
             * subscribed.
             */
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
