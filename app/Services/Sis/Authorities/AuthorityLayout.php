<?php

namespace App\Services\Sis\Authorities;

use App\Models\Sis\Enrollment;
use App\Models\Student;

/**
 * One export layout per government authority (SIS-18). Each layout lists the fields the authority asks for, the
 * columns of its file and the fields a student must have before the file is sent. Every layout is export-only and
 * marked "format not verified" until its format is checked against the authority's own specification.
 */
abstract class AuthorityLayout
{
    /** Shared field resolver. Layouts pick their columns from these keys. */
    public const FIELDS = [
        'student_no', 'name_en', 'name_ar', 'dob', 'gender', 'nationality', 'national_id', 'grade', 'campus',
        'enrolment_date', 'section', 'guardian_phone',
    ];

    abstract public function key(): string;

    public function label(): string
    {
        return __('ui.authority.'.$this->key());
    }

    /** Field keys that must be filled before the student can be reported. */
    abstract public function requiredFields(): array;

    /** Field keys in the order of the file's columns. */
    abstract public function columns(): array;

    public function formatVersion(): string
    {
        return 'unverified';
    }

    public static function for(string $authority): self
    {
        return match ($authority) {
            'khda' => new Khda,
            'noor' => new Noor,
            'madares' => new Madares,
            'adek_esis' => new AdekEsis,
            'oman_portal' => new OmanPortal,
            default => new Generic,
        };
    }

    /** One file row for an enrolment, in column order. */
    public function row(Enrollment $enrollment): array
    {
        return array_map(fn (string $field) => $this->value($field, $enrollment), $this->columns());
    }

    /** Required fields that are blank for this enrolment. */
    public function missing(Enrollment $enrollment): array
    {
        return array_values(array_filter($this->requiredFields(), fn (string $f) => blank($this->value($f, $enrollment))));
    }

    public function value(string $field, Enrollment $enrollment): ?string
    {
        /** @var Student $s */
        $s = $enrollment->student;

        return match ($field) {
            'student_no' => $s->student_no,
            'name_en' => $s->fullName(),
            'name_ar' => trim(($s->first_name_ar ?? '').' '.($s->last_name_ar ?? '')) ?: null,
            'dob' => $s->date_of_birth?->format('Y-m-d'),
            'gender' => $s->gender,
            'nationality' => $s->nationality,
            'national_id' => $s->national_id ?: $s->passport_no ?: null,
            'grade' => $enrollment->grade?->name,
            'campus' => $enrollment->campus?->name,
            'enrolment_date' => $enrollment->starts_on?->format('Y-m-d'),
            'section' => $enrollment->placements()->first()?->section?->name,
            'guardian_phone' => $s->guardians()->first()?->phone,
            default => null,
        };
    }

    /** Column titles for the file header. */
    public function headers(): array
    {
        return array_map(fn (string $f) => str_replace('_', ' ', $f), $this->columns());
    }
}
