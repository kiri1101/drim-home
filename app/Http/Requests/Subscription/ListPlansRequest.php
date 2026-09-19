<?php

declare(strict_types=1);

namespace App\Http\Requests\Subscription;

use App\Enums\PlanAudience;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListPlansRequest extends FormRequest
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
            'audience' => ['nullable', Rule::enum(PlanAudience::class)],
        ];
    }
}
