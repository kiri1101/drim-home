<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\LocationType;
use App\Services\Subscription\PlanCoverageService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewPromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_day' => ['nullable', 'required_with:last_day', 'date_format:Y-m-d'],
            'last_day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:first_day'],
            ...$this->groupRules(),
        ];
    }

    protected function groupRules(): array
    {
        return [
            'neighbourhoods' => ['nullable', 'array', 'max:200'],
            'neighbourhoods.*' => ['uuid', 'distinct', Rule::exists('locations', 'uuid')
                ->where('type', LocationType::Neighborhood->value)
                ->withoutTrashed()],
            'registered_from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'registered_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'after_or_equal:registered_from'],
        ];
    }

    protected function latestLastDay(string $firstDay): string
    {
        return CarbonImmutable::parse($firstDay)->addDays((int) config('subscription.promotion_max_days') - 1)->toDateString();
    }

    protected function today(): string
    {
        return app(PlanCoverageService::class)->today()->toDateString();
    }
}
