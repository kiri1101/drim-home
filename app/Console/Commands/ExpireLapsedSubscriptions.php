<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\SubscriptionStatus;
use App\Models\UserSubscription;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('subscriptions:expire-lapsed')]
#[Description('Flip ACTIVE subscriptions whose end date has passed to EXPIRED. Bookkeeping only — entitlement is time-based and unaffected.')]
class ExpireLapsedSubscriptions extends Command
{
    public function handle(): int
    {
        $expired = UserSubscription::query()
            ->where('status', SubscriptionStatus::ACTIVE->value)
            ->where('ends_at', '<=', now())
            ->update(['status' => SubscriptionStatus::EXPIRED->value]);

        $this->info(sprintf('Expired %d lapsed subscription(s).', $expired));

        return self::SUCCESS;
    }
}
