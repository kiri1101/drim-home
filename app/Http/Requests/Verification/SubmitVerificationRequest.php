<?php

declare(strict_types=1);

namespace App\Http\Requests\Verification;

use App\Enums\DocumentType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitVerificationRequest extends FormRequest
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
            'document_type' => ['required', 'string', Rule::in(array_column(DocumentType::cases(), 'value'))],
            'document_number' => ['required', 'string', 'min:5', 'max:50'],
            'document_file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],

            /*
             * Required for a CNI, which carries different information on each
             * face, and rejected for a passport, which has no reverse. Tying the
             * rule to the document type keeps the reviewer's set complete without
             * asking passport holders for an image that does not exist.
             */
            'document_back_file' => [
                Rule::requiredIf(fn (): bool => $this->input('document_type') === DocumentType::CNI->value),
                Rule::prohibitedIf(fn (): bool => $this->input('document_type') === DocumentType::PASSPORT->value),
                // `nullable` so the file rules below are skipped when the field is
                // legitimately absent; `required_if` still fires for a CNI.
                'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120',
            ],

            'selfie_file' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }
}
