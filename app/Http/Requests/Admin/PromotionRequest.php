<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\PlanAudience;
use Illuminate\Validation\Rule;

class PromotionRequest extends PreviewPromotionRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'plan' => ['required', 'uuid', Rule::exists('plans', 'uuid')
                ->where('audience', PlanAudience::AGENT->value)
                ->where('is_active', true)
                ->whereNot('tier_rank', 0)
                ->withoutTrashed()],
            'first_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today()],
            'last_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:first_day'],
            ...$this->groupRules(),
        ];
    }
}
