<?php

declare(strict_types=1);

namespace App\Http\Requests\Visit;

use App\Enums\DisputeOutcome;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveDisputeRequest extends FormRequest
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
            'outcome' => ['required', 'string', Rule::enum(DisputeOutcome::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function outcome(): DisputeOutcome
    {
        return DisputeOutcome::from($this->validated('outcome'));
    }
}
