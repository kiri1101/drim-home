<?php

declare(strict_types=1);

namespace App\Http\Requests\Listing;

use Illuminate\Foundation\Http\FormRequest;

class KeepListingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'listings' => ['present', 'array', 'list', 'max:100'],
            'listings.*' => ['string', 'uuid', 'distinct:ignore_case'],
        ];
    }
}
