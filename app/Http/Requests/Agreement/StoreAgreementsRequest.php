<?php

declare(strict_types=1);

namespace App\Http\Requests\Agreement;

use App\Http\Requests\Concerns\ValidatesAgreements;
use Illuminate\Foundation\Http\FormRequest;

class StoreAgreementsRequest extends FormRequest
{
    use ValidatesAgreements;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = $this->agreementRules(required: false);

        return [...$rules, 'agreements' => ['required', ...$rules['agreements']]];
    }
}
