<?php

declare(strict_types=1);

namespace App\Http\Requests\Report;

use App\Enums\ReportStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewReportRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in([ReportStatus::UPHELD->value, ReportStatus::DISMISSED->value])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function status(): ReportStatus
    {
        return ReportStatus::from($this->validated('status'));
    }
}
