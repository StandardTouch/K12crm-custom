<?php

namespace App\Services\Sis\Demo;

use App\Models\School;

/**
 * One part of the SIS demo data (years, students, timetable...). Classes in this folder are found by SisDemo
 * and run in order(). load() must be idempotent, and set is_demo on rows whose table has that column.
 */
interface SisDemoPart
{
    public function order(): int;

    /** Runs with the tenant already set to $school. */
    public function load(School $school): void;
}
