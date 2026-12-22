<?php

namespace App\Rules;

use App\Support\Tenant;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/** Like exists:table,column, but the row must belong to the current school. */
final class SchoolExists implements ValidationRule
{
    public function __construct(private string $table, private string $column = 'id') {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $sid = Tenant::id();
        if ($sid === null || ! is_scalar($value) || $value === ''
            || ! DB::table($this->table)->where($this->column, $value)->where('school_id', $sid)->exists()) {
            $fail('validation.exists')->translate();
        }
    }
}
