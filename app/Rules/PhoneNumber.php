<?php

namespace App\Rules;

use App\Support\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PhoneNumber implements ValidationRule
{
    public function __construct(private ?string $country)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (filled($value) && Phone::normalise((string) $value, $this->country) === null) {
            $fail(__('country_pack.phone_invalid'));
        }
    }
}
