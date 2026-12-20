<?php

namespace App\Services\Sis\Authorities;

/** Saudi Arabia (Noor) export layout. Format not verified against the authority's specification yet. */
class Noor extends AuthorityLayout
{
    public function key(): string
    {
        return 'noor';
    }

    public function label(): string
    {
        return 'Noor (Saudi Arabia)';
    }

    public function requiredFields(): array
    {
        return ['national_id', 'name_ar', 'dob', 'grade'];
    }

    public function columns(): array
    {
        return ['student_no', 'name_en', 'name_ar', 'national_id', 'dob', 'gender', 'grade', 'enrolment_date'];
    }
}
