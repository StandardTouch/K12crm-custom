<?php

namespace App\Services\Sis;

use App\Models\Campus;
use App\Models\Section;
use App\Models\Sis\CampusUser;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Course;
use App\Models\Sis\Room;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\Subject;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SIS > Setup > Structure: subjects, courses per grade, rooms per campus, class groups with their members,
 * staff assignments to class groups, and the campuses a teacher works at.
 *
 * Effective dates: membership and assignment rows are never edited in place once they have started.
 * A change closes the old row (ends_on = the day before the change, never before its start) and opens a new
 * one, so attendance and marks written earlier still point at the placement that was true then.
 */
class Structure
{
    /** Roles a class group assignment may take. Homeroom and head are section roles. */
    public const GROUP_ROLES = ['teacher', 'co_teacher'];

    /** Users who can be given class groups: teachers, homeroom teachers and heads of department. */
    public const STAFF_ROLES = ['Teacher', 'Homeroom teacher', 'Head of department'];

    public static function saveSubject(array $data, ?Subject $subject = null): Subject
    {
        Sis::assertEnabled();
        $code = strtoupper(trim($data['code']));
        $taken = Subject::where('code', $code)->when($subject, fn ($q) => $q->where('id', '!=', $subject->id))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['code' => __('sis_structure.errors.code_taken')]);
        }

        $attrs = [
            'code' => $code,
            'name_en' => trim($data['name_en']),
            'name_ar' => $data['name_ar'] ?? null,
            'is_core' => (bool) ($data['is_core'] ?? false),
            'head_user_id' => ! empty($data['head_user_id']) ? (int) $data['head_user_id'] : null,
        ];

        return self::save(Subject::class, $subject, $attrs, 'structure.subject');
    }

    public static function saveCourse(array $data, ?Course $course = null): Course
    {
        Sis::assertEnabled();
        $attrs = [
            'subject_id' => (int) $data['subject_id'],
            'grade_id' => (int) $data['grade_id'],
            'curriculum_id' => $data['curriculum_id'] ?? null,
            'credits' => $data['credits'] ?? null,
            'is_mandatory' => (bool) ($data['is_mandatory'] ?? true),
            'is_elective' => (bool) ($data['is_elective'] ?? false),
        ];
        if ($attrs['is_elective']) {
            $attrs['is_mandatory'] = false;
        }

        return self::save(Course::class, $course, $attrs, 'structure.course');
    }

    public static function saveRoom(array $data, ?Room $room = null): Room
    {
        Sis::assertEnabled();

        return self::save(Room::class, $room, [
            'campus_id' => (int) $data['campus_id'],
            'name' => trim($data['name']),
            'capacity' => $data['capacity'] ?? null,
        ], 'structure.room');
    }

    public static function saveClassGroup(array $data, ?ClassGroup $group = null): ClassGroup
    {
        Sis::assertEnabled();

        return self::save(ClassGroup::class, $group, [
            'course_id' => (int) $data['course_id'],
            'section_id' => $data['section_id'] ?? null,
            'academic_year_id' => (int) $data['academic_year_id'],
            'campus_id' => (int) $data['campus_id'],
            'name' => trim($data['name']),
            'code' => isset($data['code']) && $data['code'] !== '' ? strtoupper(trim($data['code'])) : null,
        ], 'structure.class_group');
    }

    /**
     * Adds students to a class group from a date. Students already in the group on that date are skipped.
     * Returns how many were added.
     *
     * @param  list<int>  $studentIds
     */
    public static function addMembers(ClassGroup $group, array $studentIds, Carbon $startsOn, ?User $by = null): int
    {
        Sis::assertEnabled();
        $ids = Student::whereIn('id', array_map('intval', $studentIds))->pluck('id')->all();

        return DB::transaction(function () use ($group, $ids, $startsOn, $by) {
            $added = [];
            foreach ($ids as $studentId) {
                $active = ClassGroupMember::where('class_group_id', $group->id)->where('student_id', $studentId)
                    ->onDate($startsOn->toDateString())->exists();
                if ($active) {
                    continue;
                }
                ClassGroupMember::create([
                    'school_id' => $group->school_id, 'class_group_id' => $group->id,
                    'student_id' => $studentId, 'starts_on' => $startsOn->toDateString(),
                ]);
                $added[] = $studentId;
            }

            if ($added) {
                SisAudit::record('structure.class_group.members_added', $group, null,
                    ['student_ids' => $added, 'starts_on' => $startsOn->toDateString()], 'ui', $by);
            }

            return count($added);
        });
    }

    /** Bulk add: every student on a section's roster on a date joins the class group. */
    public static function addFromSection(ClassGroup $group, Section $section, Carbon $startsOn, ?User $by = null): int
    {
        Sis::assertEnabled();
        $ids = SectionPlacement::onDate($startsOn->toDateString())->where('section_id', $section->id)->pluck('student_id')->all();

        return self::addMembers($group, $ids, $startsOn, $by);
    }

    /** Ends a membership on a date. The row stays, so past attendance and marks keep their link. */
    public static function endMember(ClassGroupMember $member, Carbon $endsOn, ?User $by = null): ClassGroupMember
    {
        Sis::assertEnabled();
        $before = ['ends_on' => $member->ends_on?->toDateString()];
        $member->update(['ends_on' => self::closingDay($member->starts_on, $endsOn)->toDateString()]);
        SisAudit::record('structure.class_group.member_ended', $member, $before, ['ends_on' => $member->ends_on->toDateString()], 'ui', $by);

        return $member->fresh();
    }

    /**
     * Gives a class group to a staff user from a date. When $replaces is given, or the role is teacher and a
     * teacher is already active on that date, that row is closed the day before and points at the new row.
     */
    public static function assignToGroup(ClassGroup $group, User $user, string $role, Carbon $startsOn, ?StaffAssignment $replaces = null, ?User $by = null): StaffAssignment
    {
        Sis::assertEnabled();
        if (! in_array($role, self::GROUP_ROLES, true)) {
            throw ValidationException::withMessages(['role' => __('sis_structure.errors.role')]);
        }

        return DB::transaction(function () use ($group, $user, $role, $startsOn, $replaces, $by) {
            $day = $startsOn->toDateString();
            $current = $replaces;
            if (! $current && $role === 'teacher') {
                $current = StaffAssignment::where('class_group_id', $group->id)->where('role', 'teacher')
                    ->onDate($day)->lockForUpdate()->first();
            }
            if ($current && ($current->class_group_id !== $group->id || ! $current->starts_on->lte($startsOn) || ($current->ends_on && $current->ends_on->lt($startsOn)))) {
                throw ValidationException::withMessages(['replaces_id' => __('sis_structure.errors.replace_not_active')]);
            }

            $new = StaffAssignment::create([
                'school_id' => $group->school_id, 'user_id' => $user->id, 'class_group_id' => $group->id,
                'role' => $role, 'starts_on' => $day,
            ]);

            if ($current) {
                $current->update(['ends_on' => self::closingDay($current->starts_on, $startsOn)->toDateString(), 'replaced_by' => $new->id]);
            }

            SisAudit::record('structure.class_group.assigned', $group, $current ? ['user_id' => $current->user_id] : null,
                ['user_id' => $user->id, 'role' => $role, 'starts_on' => $day], 'ui', $by);

            return $new;
        });
    }

    /** Ends a class group assignment on a date (the row stays). */
    public static function endAssignment(StaffAssignment $assignment, Carbon $endsOn, ?User $by = null): StaffAssignment
    {
        Sis::assertEnabled();
        $assignment->update(['ends_on' => self::closingDay($assignment->starts_on, $endsOn)->toDateString()]);
        SisAudit::record('structure.class_group.unassigned', $assignment, null, ['ends_on' => $assignment->ends_on->toDateString()], 'ui', $by);

        return $assignment->fresh();
    }

    /**
     * Sets the campuses a staff user works at. No campuses means every campus (the rule in SisPolicy).
     *
     * @param  list<int>  $campusIds
     */
    public static function setCampuses(User $user, array $campusIds, ?User $by = null): void
    {
        Sis::assertEnabled();
        $ids = Campus::whereIn('id', array_map('intval', $campusIds))->pluck('id')->all();

        DB::transaction(function () use ($user, $ids, $by) {
            $before = CampusUser::where('user_id', $user->id)->pluck('campus_id')->map(fn ($id) => (int) $id)->values()->all();
            CampusUser::where('user_id', $user->id)->delete();
            foreach ($ids as $campusId) {
                CampusUser::create(['school_id' => Tenant::id(), 'user_id' => $user->id, 'campus_id' => $campusId]);
            }
            SisAudit::record('structure.campus_user', $user, ['campus_ids' => $before], ['campus_ids' => $ids], 'ui', $by);
        });
    }

    /** Staff users who can be given class groups in the current school. */
    public static function staffOptions()
    {
        return User::whereHas('roles', fn ($q) => $q->where('roles.school_id', Tenant::id())->whereIn('roles.name', self::STAFF_ROLES))
            ->orderBy('name')->get(['id', 'name']);
    }

    /** Last day of the old row: the day before the change, but never before the row started. */
    private static function closingDay(Carbon $start, Carbon $change): Carbon
    {
        $end = $change->copy()->startOfDay()->subDay();

        return $end->lt($start) ? $start->copy() : $end;
    }

    /**
     * Creates or updates one row of a SIS structure table, inside the current school, and writes the audit row.
     *
     * @param  class-string<Model>  $class
     */
    private static function save(string $class, ?Model $model, array $attrs, string $action): Model
    {
        $before = $model?->only(array_keys($attrs));
        if ($model) {
            $model->update($attrs);
        } else {
            $model = $class::create($attrs + ['school_id' => Tenant::id()]);
        }
        SisAudit::record($before === null ? "{$action}.create" : "{$action}.update", $model, $before, $model->only(array_keys($attrs)));

        return $model;
    }
}
