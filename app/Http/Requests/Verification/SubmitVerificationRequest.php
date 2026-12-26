<?php

declare(strict_types=1);

namespace App\Http\Requests\Verification;

use App\Enums\AgreementDocument;
use App\Enums\DocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'document_type' => ['required', 'string', Rule::in(array_column(DocumentType::cases(), 'value'))],
            'document_number' => ['required', 'string', 'min:5', 'max:50'],
            'document_file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],

            'document_back_file' => [
                Rule::requiredIf(fn (): bool => $this->input('document_type') === DocumentType::CNI->value),
                Rule::prohibitedIf(fn (): bool => $this->input('document_type') === DocumentType::PASSPORT->value),
                'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120',
            ],

            'selfie_file' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],

            'identity_agreement' => [
                Rule::requiredIf((bool) config('agreements.required')),
                'nullable', 'string', Rule::in([AgreementDocument::IDENTITY->version()]),
            ],
        ];
    }
}
