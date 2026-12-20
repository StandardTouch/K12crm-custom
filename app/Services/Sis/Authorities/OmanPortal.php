<?php

namespace App\Services\Sis\Authorities;

/** Oman (MoE portal) export layout. Format not verified against the authority's specification yet. */
class OmanPortal extends AuthorityLayout
{
    public function key(): string
    {
        return 'oman_portal';
    }

    public function label(): string
    {
        return 'Oman (MoE Educational Portal)';
    }

    public function requiredFields(): array
    {
        return ['national_id', 'dob', 'grade'];
    }

    public function columns(): array
    {
        return ['student_no', 'name_en', 'national_id', 'dob', 'gender', 'grade', 'enrolment_date'];
    }
}
