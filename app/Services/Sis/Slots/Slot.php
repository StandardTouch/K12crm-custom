<?php

namespace App\Services\Sis\Slots;

/**
 * A piece of screen that a lane adds without editing the host page.
 * Each slot is a class in one of the folders next to this file. Its Vue component lives at:
 *   StudentTabs    -> resources/js/Pages/Sis/Students/Tabs/{Component}.vue    (props: data, student)
 *   HomeWidgets    -> resources/js/Pages/Sis/Home/Widgets/{Component}.vue     (props: data)
 *   ParentSections -> resources/js/Pages/Sis/Parent/Sections/{Component}.vue  (props: data, student)
 * where {Component} is the class short name (e.g. AttendanceTab).
 */
interface Slot
{
    /** Unique key, used in URLs (?tab=key). */
    public function key(): string;

    /** Sort order. Lower comes first. */
    public function order(): int;

    /** Translation key for the label (PHP lang, e.g. 'sis_attendance.tab'). */
    public function label(): string;

    /** Whether this viewer may see it for this subject. Must run the record-level checks. */
    public function visible(object $viewer, ?object $subject = null): bool;

    /** Data for the Vue component. Only called when the slot is shown. */
    public function props(object $viewer, ?object $subject = null): array;
}
