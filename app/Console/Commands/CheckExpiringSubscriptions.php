<?php

declare(strict_types=1);

namespace App\Console\Commands;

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
#[Description('Find active subscriptions ending inside the reminder window and dispatch SubscriptionExpiring events. Phase 10 will turn these into user notifications.')]
class CheckExpiringSubscriptions extends Command
{
    public function handle(): int
    {
        $days = (int) $this->option('days');

        if ($days <= 0) {
            $this->error('--days must be a positive integer.');

            return self::FAILURE;
        }

        $now = Carbon::now();
        $windowEnd = $now->copy()->addDays($days);

        $subscriptions = UserSubscription::query()
            ->where('status', SubscriptionStatus::ACTIVE)
            ->whereBetween('ends_at', [$now, $windowEnd])
            ->get();

        foreach ($subscriptions as $subscription) {
            $daysUntilExpiry = max(0, (int) floor($now->diffInDays($subscription->ends_at, absolute: false)));

            SubscriptionExpiring::dispatch($subscription, $daysUntilExpiry);
        }

        $this->info(sprintf('Dispatched %d SubscriptionExpiring event(s) for window of %d day(s).', $subscriptions->count(), $days));

        return self::SUCCESS;
    }
}
