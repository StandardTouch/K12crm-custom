<?php

namespace App\Services\Sis\Authorities;

/** Abu Dhabi (ADEK eSIS) export layout. Format not verified against the authority's specification yet. */
class AdekEsis extends AuthorityLayout
{
    public function key(): string
    {
        return 'adek_esis';
    }

    public function label(): string
    {
        return 'ADEK eSIS (Abu Dhabi)';
    }

    public function requiredFields(): array
    {
        return ['nationality', 'dob', 'grade', 'national_id'];
    }

    public function columns(): array
    {
        return ['student_no', 'name_en', 'nationality', 'national_id', 'dob', 'gender', 'grade', 'section'];
    }
}
