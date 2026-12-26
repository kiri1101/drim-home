<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Listing\ListingQuotaService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('listings:enforce-quota')]
#[Description('Return the extra listings of every over-limit agent to draft and notify them. Covers both a lapsed plan and an admin lowering an allowance.')]
class EnforceListingQuota extends Command
{
    public function handle(ListingQuotaService $quota): int
    {
        $swept = $quota->sweepOverLimitAgents();

        $this->info(sprintf('Swept %d agent(s) over their listing allowance.', $swept));

        return self::SUCCESS;
    }
}
