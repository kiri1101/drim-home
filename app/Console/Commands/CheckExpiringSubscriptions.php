<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\PlanAudience;
use App\Enums\SubscriptionStatus;
use App\Events\Subscriptions\SubscriptionExpiring;
use App\Models\UserSubscription;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('subscriptions:check-expiring
    {--days=3 : Reminder window in days before expiry (default 3)}
')]
#[Description('Find active renter subscriptions ending inside the reminder window and dispatch SubscriptionExpiring events. Agents are covered by plans:remind-ending.')]
class CheckExpiringSubscriptions extends Command
{
    private const SCAN_CHUNK_SIZE = 200;

    public function handle(): int
    {
        $days = (int) $this->option('days');

        if ($days <= 0) {
            $this->error('--days must be a positive integer.');

            return self::FAILURE;
        }

        $now = Carbon::now();
        $windowEnd = $now->copy()->addDays($days);

        $dispatched = 0;

        UserSubscription::query()
            ->with('user')
            ->whereRelation('plan', 'audience', PlanAudience::RENTER->value)
            ->where('status', SubscriptionStatus::ACTIVE)
            ->whereBetween('ends_at', [$now, $windowEnd])
            ->chunkById(self::SCAN_CHUNK_SIZE, function ($subscriptions) use ($now, &$dispatched): void {
                foreach ($subscriptions as $subscription) {
                    $daysUntilExpiry = max(0, (int) floor($now->diffInDays($subscription->ends_at, absolute: false)));

                    SubscriptionExpiring::dispatch($subscription, $daysUntilExpiry);
                    $dispatched++;
                }
            });

        $this->info(sprintf('Dispatched %d SubscriptionExpiring event(s) for window of %d day(s).', $dispatched, $days));

        return self::SUCCESS;
    }
}
