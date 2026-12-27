<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Enums\AgreementDocument;
use Illuminate\Validation\Rule;

trait ValidatesAgreements
{
    protected function agreementRules(bool $required): array
    {
        $documents = AgreementDocument::forAccount();
        $rules = ['agreements' => ['array:'.implode(',', array_column($documents, 'value'))]];

        foreach ($documents as $document) {
            $rules["agreements.{$document->value}"] = [
                $required ? 'required' : 'sometimes', 'string', Rule::in([$document->version()]),
            ];
        }

        return $rules;
    }
}
