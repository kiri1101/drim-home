<?php

declare(strict_types=1);

namespace App\Http\Requests\Report;

use App\Enums\ReportReason;
use App\Models\MarketActivity;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitReportRequest extends FormRequest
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
            'target_type' => ['required', 'string', 'in:user,listing'],
            'target_id' => ['required', 'string'],
            'reason' => ['required', 'string', Rule::enum(ReportReason::class)],
            'details' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function reason(): ReportReason
    {
        return ReportReason::from($this->validated('reason'));
    }

    /**
     * Resolve the target model from `target_type` + `target_id` (UUID).
     * Returns null if not found; controller maps null to a 404.
     */
    public function resolveTarget(): ?Model
    {
        $type = $this->validated('target_type');
        $id = $this->validated('target_id');

        return match ($type) {
            'user' => User::query()->where('uuid', $id)->first(),
            'listing' => MarketActivity::query()->where('uuid', $id)->first(),
            default => null,
        };
    }
}
