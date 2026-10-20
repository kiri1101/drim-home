<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Str;

/**
 * Trims and lowercases the request's `email` before validation (#225).
 *
 * PostgreSQL compares text case-sensitively and phone keyboards capitalise the
 * first letter of a field, so an address must be compared in one form only:
 * the one `User` stores. Normalising here, before the rules run, means
 * `unique:users,email` and every lookup that follows see that stored form, so
 * "Aicha@Mail.com" signs in to, resets and collides with "aicha@mail.com".
 */
trait NormalizesEmail
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
    }
}
