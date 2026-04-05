<?php

declare(strict_types=1);

namespace App\Http\Requests\Visit;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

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
        return [
            'market_activity_id' => ['required', 'string', 'uuid'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
            'visit_fee' => ['nullable', 'numeric', 'min:500', 'max:100000'],
        ];
    }
}
