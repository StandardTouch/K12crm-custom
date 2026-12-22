<?php

namespace App\Rules;

use App\Models\User;
use App\Support\Tenant;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The value must be the id of a staff member of the current school. */
final class SchoolStaff implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $sid = Tenant::id();
        if ($sid === null || ! is_numeric($value) || ! User::query()->staffOf($sid)->whereKey((int) $value)->exists()) {
            $fail('validation.exists')->translate();
        }
    }
}
