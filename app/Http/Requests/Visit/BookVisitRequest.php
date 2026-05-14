<?php

declare(strict_types=1);

namespace App\Http\Requests\Visit;

use App\Enums\BookingPaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxDays = config('visits.max_schedule_days');

        return [
            'market_activity_id' => ['required', 'string', 'uuid'],
            'scheduled_at' => ['nullable', 'date', 'after:now', "before:+{$maxDays} days"],
            'payment_method' => [
                'nullable', 'string',
                Rule::in(array_column(BookingPaymentMethod::cases(), 'value')),
            ],
            'return_url' => ['nullable', 'string', 'url', 'max:2048'],
        ];
    }
}
