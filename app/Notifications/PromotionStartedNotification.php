<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\PromotionalCampaign;
use App\Notifications\Concerns\NamesPlanEnd;
use App\Services\Listing\ListingQuotaService;
use App\Services\Subscription\PlanCoverageService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;

class PromotionStartedNotification extends QueuedNotification
{
    use NamesPlanEnd;

    public function __construct(public readonly PromotionalCampaign $promotion) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function withDelay(object $notifiable): array
    {
        $today = app(PlanCoverageService::class)->today()->toDateString();

        return ['mail' => Carbon::parse($today.' '.config('subscription.reminder_time'))];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->promotion->fresh()?->isLive() ?? false;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $promotion = $this->promotion->fresh('plan');
        $limit = app(ListingQuotaService::class)->limitOf($promotion->plan);
        $lastDay = app(PlanCoverageService::class)->ofPromotion($promotion->name, $promotion->ends_at->toImmutable())->lastDay();
        $words = ['plan' => $promotion->plan->name, 'name' => $promotion->name, 'date' => $this->day($lastDay->toDateString()), 'limit' => $limit];

        return (new MailMessage)
            ->subject(__('notifications.promotion_started.subject', $words))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]))
            ->line(__('notifications.promotion_started.'.($limit === null ? 'unlimited' : 'limited'), $words))
            ->action(__('notifications.promotion_started.action'), $this->page('/agent/annonces'));
    }
}
