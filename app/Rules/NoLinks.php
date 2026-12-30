<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects links in names. Spammers register other people's addresses with an advert as the
 * name, hoping it gets quoted in an email we send. Dots alone are fine ("will.i.am").
 */
class NoLinks implements ValidationRule
{
    private const PATTERN = '~https?:|www\.|[a-z0-9-]\.[a-z]{2,}/~i';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match(self::PATTERN, $value)) {
            $fail('The :attribute cannot contain a link.');
        }
    }
}
