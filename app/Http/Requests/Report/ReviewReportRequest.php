<?php

declare(strict_types=1);

namespace App\Http\Requests\Report;

use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Models\Report;
use App\Services\Report\ReportService;
use Closure;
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

    /**
     * A freeze only means something on an upheld report against an agent.
     *
     * Both mismatches are rejected rather than ignored. An admin who ticks
     * "freeze publishing" and gets no freeze has been told the opposite of what
     * happened — and unlike most validation failures, the damage is invisible:
     * they close the screen believing someone has been stopped from trading.
     *
     * Rejecting also keeps the review atomic. Nothing is written, so the admin
     * can correct the request and resubmit against a report that is still
     * pending, rather than discovering the outcome is already recorded.
     */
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

            // Same predicate AgentPublishingService::assertIsAgent uses. If these
            // ever diverge, the guard passes and the service throws — a 500 on a
            // request the API said was valid.
            if (! app(ReportService::class)->targetUser($report)->hasRole(UserRole::Agent->value)) {
                $fail('Publishing can only be frozen when the report resolves to an agent.');
            }
        };
    }
}
