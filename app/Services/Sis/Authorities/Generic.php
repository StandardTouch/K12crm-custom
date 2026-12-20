<?php

namespace App\Services\Sis\Authorities;

/** Other authority export layout. Format not verified against the authority's specification yet. */
class Generic extends AuthorityLayout
{
    public function key(): string
    {
        return 'other';
    }

    public function label(): string
    {
        return 'Other authority (generic)';
    }

    public function requiredFields(): array
    {
        return ['student_no', 'name_en', 'dob'];
    }

    public function columns(): array
    {
        return ['student_no', 'name_en', 'dob', 'gender', 'grade', 'campus', 'enrolment_date'];
    }
}
