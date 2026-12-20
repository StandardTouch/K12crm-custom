<?php

namespace App\Services\Sis;

use App\Models\Guardian;
use App\Models\Sis\CampusUser;
use App\Models\Student;
use App\Models\User;

/**
 * Record-level access rules for SIS. Controllers, exports, file links and jobs all ask here.
 *
 * S0 is a skeleton: the student checks are permissive for now, and later lanes tighten them.
 *  - S1 teachers see students only through an active staff assignment on the date asked about.
 *  - S2 guardians see a child only through student_guardian.can_view and not restricted.
 *  - S7 students see only their own published items.
 * campusIds() is real already: campus-bound staff see only their campuses.
 */
class SisPolicy
{
    /** Later lanes: a guardian sees one child; staff see students through assignments. S0 allows every student in the school. */
    public static function canSeeStudent(User|Guardian $who, Student $student): bool
    {
        return true;
    }

    /** Student ids this user may see. Null means all students in the school (S0 default). */
    public static function visibleStudentIds(User $user): ?array
    {
        return null;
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
}
