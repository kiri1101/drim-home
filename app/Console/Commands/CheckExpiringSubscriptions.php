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
    /** Rows read per scan iteration. Bounds peak memory on a wide window. */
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

        /*
         * Chunked rather than ->get() (audit MED-3). user_subscriptions is a
         * core growing table and the window widens with --days, so a single
         * read is unbounded in principle. Unlike the overdue-visit scan these
         * rows stay in the result set — chunkById is still the right choice,
         * since an id cursor is stable regardless.
         *
         * `user` is eager-loaded per chunk: the listener notifies each
         * subscription's user, which was otherwise one query per row (#230).
         */
        UserSubscription::query()
            ->with('user')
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
