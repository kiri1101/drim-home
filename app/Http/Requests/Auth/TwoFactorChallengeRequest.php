<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

class TwoFactorChallengeRequest extends TwoFactorConfirmRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required_without:recovery_code', 'prohibits:recovery_code', 'string', 'max:20'],
            'recovery_code' => ['required_without:code', 'string', 'max:40'],
        ];
    }
}
