<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\PromotionalCampaign;
use App\Services\Subscription\PromotionDeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GivePromotion implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public readonly PromotionalCampaign $promotion) {}

    public function handle(PromotionDeliveryService $delivery): void
    {
        if ($delivery->giveNextBatch($this->promotion)) {
            self::dispatch($this->promotion);
        }
    }
}
