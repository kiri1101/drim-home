<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\GivePromotion;
use App\Models\PromotionalCampaign;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('promotions:give')]
#[Description('Give every running promotion to the agents who should have it and do not yet.')]
class GivePromotions extends Command
{
    public function handle(): int
    {
        $running = PromotionalCampaign::query()->promotions()
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->get();

        $running->each(fn (PromotionalCampaign $promotion) => GivePromotion::dispatch($promotion));

        $this->info("Running promotions: {$running->count()}.");

        return self::SUCCESS;
    }
}
