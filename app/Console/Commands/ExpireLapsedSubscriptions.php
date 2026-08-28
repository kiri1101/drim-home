<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\SubscriptionStatus;
use App\Models\UserSubscription;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Close the subscription lifecycle (audit #51 / QUAL-11).
 *
 * `SubscriptionStatus` shipped with four cases and only `ACTIVE` was ever
 * written, so a subscription that ended last month still described itself as
 * active. Entitlement was never affected — every resolver already requires
 * `ends_at > now` — but the column lied to anyone reading it directly, including
 * the admin metrics and any future client.
 *
 * **This is a bookkeeping sweep, not an entitlement one.** It must not change who
 * can do what, and a test pins exactly that: the grace window is resolved purely
 * on `ends_at`, never on `status`, so flipping a row leaves a user's grace period
 * untouched. If that ever stops being true, this command would silently end
 * everyone's grace early.
 */
#[Signature('subscriptions:expire-lapsed')]
#[Description('Flip ACTIVE subscriptions whose end date has passed to EXPIRED. Bookkeeping only — entitlement is time-based and unaffected.')]
class ExpireLapsedSubscriptions extends Command
{
    public function handle(): int
    {
        /*
         * One UPDATE rather than a chunked loop. There is nothing to compute per
         * row and no side effect to fire — no notification, no event — so reading
         * the rows into PHP only to write them straight back would be pure cost.
         * `CANCELLED` rows are excluded by the status filter: cancellation is a
         * deliberate act with its own timestamp, and rewriting it as the blander
         * "expired" would destroy that distinction.
         */
        $expired = UserSubscription::query()
            ->where('status', SubscriptionStatus::ACTIVE->value)
            ->where('ends_at', '<=', now())
            ->update(['status' => SubscriptionStatus::EXPIRED->value]);

        $this->info(sprintf('Expired %d lapsed subscription(s).', $expired));

        return self::SUCCESS;
    }
}
