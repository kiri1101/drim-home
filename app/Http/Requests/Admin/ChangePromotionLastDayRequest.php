<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

class ChangePromotionLastDayRequest extends PreviewPromotionRequest
{
    public function rules(): array
    {
        $firstDay = $this->route('promotion')->starts_at->toImmutable()->setTimezone(config('subscription.timezone'))->toDateString();

        return [
            'last_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today(), 'before_or_equal:'.$this->latestLastDay($firstDay)],
        ];
    }
}
