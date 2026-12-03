<?php

namespace App\Http\Requests\Administration;

use Illuminate\Support\Str;

/**
 * Sign-in lowercases the email (fortify.lowercase_usernames) and PostgreSQL compares text case-sensitively: an account
 * stored with capitals could never sign in, and the unique rule would not see «Ana@…» and «ana@…» as the same email.
 */
trait NormalizesAccountEmail
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }
}
