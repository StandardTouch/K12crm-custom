<?php

namespace App\Services\Sis;

use App\Models\Guardian;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\CampusUser;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Record-level access rules for SIS. Controllers, exports, file links and jobs all ask here.
 *
 *  - Staff with a whole-school permission (sis_students.edit, sis_attendance.view_all, sis_students.view_sensitive,
 *    or the Principal role) see every student. Everyone else sees students through an active staff assignment
 *    on today's date (section placements, or class group members).
 *  - Campus-bound staff (campus_user rows) see only students with an active enrollment at their campuses.
 *  - Guardians see a child only through sis_student_guardian.can_view and not restricted, once SIS is on. A child with
 *    no link rows falls back to the same family_id. With SIS off, every child of the family.
 *  - Students (S7) see only their own published items: not built yet.
 */
class SisPolicy
{
    /** Can this staff user or guardian open this student? */
    public static function canSeeStudent(User|Guardian $who, Student $student): bool
    {
        if ($who instanceof Guardian) {
            return self::guardianCanSee($who, $student);
        }

        $ids = self::visibleStudentIds($who);
        if ($ids !== null && ! in_array($student->id, $ids, true)) {
            return false;
        }

        $campuses = self::campusIds($who);

        return $campuses === null || self::activeAt($student, $campuses);
    }

    /**
     * Student ids this user may see today. Null means every student in the school.
     *
     * @return list<int>|null
     */
    public static function visibleStudentIds(User $user): ?array
    {
        if (self::seesWholeSchool($user)) {
            return null;
        }

        $today = Carbon::today()->toDateString();
        $sectionIds = StaffAssignment::where('user_id', $user->id)->onDate($today)->whereNotNull('section_id')->pluck('section_id');
        $groupIds = StaffAssignment::where('user_id', $user->id)->onDate($today)->whereNotNull('class_group_id')->pluck('class_group_id');

        return SectionPlacement::onDate($today)->whereIn('section_id', $sectionIds)->pluck('student_id')
            ->merge(ClassGroupMember::onDate($today)->whereIn('class_group_id', $groupIds)->pluck('student_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Limits a student query to what this user may see (ids and campuses). Use it on every student list.
     */
    public static function scopeStudents(Builder $query, User $user): Builder
    {
        $ids = self::visibleStudentIds($user);
        if ($ids !== null) {
            $query->whereIn('students.id', $ids);
        }

        $campuses = self::campusIds($user);
        if ($campuses !== null) {
            $query->whereIn('students.id', Enrollment::where('status', 'active')->whereIn('campus_id', $campuses)->select('student_id'));
        }

        return $query;
    }

    /**
     * Campus ids the user is bound to in the current school. Null means unrestricted: a user with no
     * campus_user rows sees every campus.
     *
     * @return list<int>|null
     */
    public static function campusIds(User $user): ?array
    {
        $ids = CampusUser::where('user_id', $user->id)->pluck('campus_id')->map(fn ($id) => (int) $id)->values()->all();

        return $ids ?: null;
    }

    /**
     * Whole-school staff: registrars and admins (sis_students.edit), view-all attendance, sensitive view, principals and group administrators,
     * the nurse (sis_clinic.view), counsellors (sis_support.view) and safeguarding staff (sis_safeguarding.view). The last
     * three need every student for referrals and cases. Teachers are not whole-school.
     */
    public static function seesWholeSchool(User $user): bool
    {
        return $user->can('sis_students.edit')
            || $user->can('sis_attendance.view_all')
            || $user->can('sis_students.view_sensitive')
            || $user->can('sis_clinic.view')
            || $user->can('sis_support.view')
            || $user->can('sis_safeguarding.view')
            || $user->hasRole(['Principal', 'Group administrator']);
    }

    private static function guardianCanSee(Guardian $guardian, Student $student): bool
    {
        if ($guardian->family_id !== $student->family_id) {
            return false;
        }

        // With SIS off the parent portal behaves as before: every child of the family.
        if (! Sis::enabled()) {
            return true;
        }

        $links = StudentGuardian::where('student_id', $student->id);
        if (! (clone $links)->exists()) {
            return true;
        }

        $row = (clone $links)->where('guardian_id', $guardian->id)->first();

        return $row !== null && $row->can_view && ! $row->restricted;
    }

    /** Has an active enrollment at one of these campuses. */
    private static function activeAt(Student $student, array $campusIds): bool
    {
        return Enrollment::where('student_id', $student->id)->where('status', 'active')->whereIn('campus_id', $campusIds)->exists();
    }
}
