<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Enums\PromotionStatus;
use App\Services\Subscription\PlanCoverageService;
use App\Services\Subscription\PromotionForecast;
use App\Services\Subscription\PromotionGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PromotionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $forecast = app(PromotionForecast::class);
        $status = $this->status();
        $schedule = $forecast->schedule($this->starts_at->toImmutable()->max($this->updated_at), $this->ends_at->toImmutable(), $this->stopped_at !== null);

        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'status' => $status->value,
            'plan' => ['id' => $this->plan->uuid, 'name' => $this->plan->name],
            'group' => [
                'neighbourhoods' => app(PromotionGroup::class)->neighbourhoods($this->config ?? [])
                    ->map(fn ($location): array => ['id' => $location->uuid, 'name' => $location->name])
                    ->all(),
                'registered_from' => $this->config['registered_from'] ?? null,
                'registered_until' => $this->config['registered_until'] ?? null,
            ],
            'first_day' => $this->starts_at->toImmutable()->setTimezone(config('subscription.timezone'))->toDateString(),
            'last_day' => $schedule['last_day'],
            'days_left' => $status === PromotionStatus::RUNNING
                ? (int) round(app(PlanCoverageService::class)->today()->diffInDays($schedule['last_day']))
                : null,
            'schedule' => $schedule,
            'agents_count' => $forecast->agentsCount($this->resource),
            'stopped_at' => $this->stopped_at,
            'created_by' => $this->creator?->first_name,
            'created_at' => $this->created_at,
        ];
    }
}
