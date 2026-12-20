<?php

namespace App\Services\Sis\Authorities;

/** Saudi Arabia (Madares) export layout. Format not verified against the authority's specification yet. */
class Madares extends AuthorityLayout
{
    public function key(): string
    {
        return 'madares';
    }

    public function label(): string
    {
        return 'Madares (Saudi Arabia)';
    }

    public function requiredFields(): array
    {
        return ['national_id', 'dob', 'grade'];
    }

    public function columns(): array
    {
        return ['student_no', 'name_en', 'name_ar', 'national_id', 'dob', 'gender', 'grade', 'guardian_phone'];
    }
}
