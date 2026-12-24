<?php

declare(strict_types=1);

namespace App\Http\Requests\Report;

use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Models\Report;
use App\Services\Report\ReportService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in([ReportStatus::UPHELD->value, ReportStatus::DISMISSED->value])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'freeze_publishing' => ['sometimes', 'boolean', $this->freezeIsApplicable()],
        ];
    }

    public function status(): ReportStatus
    {
        return ReportStatus::from($this->validated('status'));
    }

    public function freezePublishing(): bool
    {
        return $this->boolean('freeze_publishing');
    }

    private function freezeIsApplicable(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! $this->boolean('freeze_publishing')) {
                return;
            }

            if ($this->input('status') !== ReportStatus::UPHELD->value) {
                $fail('Publishing can only be frozen on an upheld report.');

                return;
            }

            $report = $this->route('report');

            if (! $report instanceof Report) {
                return;
            }

            if (! app(ReportService::class)->targetUser($report)->hasRole(UserRole::Agent->value)) {
                $fail('Publishing can only be frozen when the report resolves to an agent.');
            }
        };
    }
}
