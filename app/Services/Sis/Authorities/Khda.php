<?php

namespace App\Services\Sis\Authorities;

/** Dubai (KHDA) export layout. Format not verified against the authority's specification yet. */
class Khda extends AuthorityLayout
{
    public function key(): string
    {
        return 'khda';
    }

    public function label(): string
    {
        return 'KHDA (Dubai)';
    }

    public function requiredFields(): array
    {
        return ['national_id', 'nationality', 'dob', 'grade', 'enrolment_date'];
    }

    public function columns(): array
    {
        return ['student_no', 'name_en', 'national_id', 'nationality', 'dob', 'gender', 'grade', 'enrolment_date'];
    }
}
