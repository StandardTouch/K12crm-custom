<?php

namespace App\Services\Sis\Demo;

use App\Models\Sis\AcademicYear;
use App\Models\Sis\Enrollment;
use App\Models\Sis\House;
use App\Models\Sis\HousePoint;
use App\Models\Sis\JournalEntry;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\PickupPerson;
use App\Models\Sis\StudentAccount;
use App\Models\Student;
use App\Models\School;
use App\Models\User;
use App\Services\Sis\Houses;
use App\Services\Sis\Safety;
use App\Services\Sis\Sis;
use App\Services\Sis\StudentPortal;
use App\Services\Sis\Wellbeing;
use App\Services\Sis\Journal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * People and wellbeing demo data (order 60, after the students). Idempotent: each item is added only if it is missing.
 *  - Two students have medical alerts (one for all staff, one for teachers), one has an approved pickup person.
 *  - The first student has a commendation; the second has a learning support plan.
 *  - Three houses, each with a few students and some points.
 *  - Every Grade 6+ student gets a portal login with the password demo1234 (username = student number).
 *  - One early-years journal entry, approved (the demo skips the second-person step).
 */
class PeopleDemo implements SisDemoPart
{
    public const PASSWORD = 'demo1234';

    public function order(): int
    {
        return 60;
    }

    public function load(School $school): void
    {
        $year = Sis::currentYear();
        if (! $year) {
            return;
        }
        $students = $this->students($year);
        if ($students->isEmpty()) {
            return;
        }
        $actor = $this->actor((int) $school->id);
        if (! $actor) {
            return;
        }

        $this->medical($students, $actor);
        $this->behaviourAndSupport($students, $actor);
        $this->houses($students, $actor);
        $this->portalLogins($students);
        $this->journal($students, $actor);
    }

    /** @return \Illuminate\Support\Collection<int, Student> */
    private function students(AcademicYear $year)
    {
        $ids = Enrollment::where('status', 'active')->where('academic_year_id', $year->id)->pluck('student_id')->unique();

        return Student::whereIn('id', $ids)->orderBy('id')->get();
    }

    /** A registrar or teacher signs the demo records. */
    private function actor(int $schoolId): ?User
    {
        foreach (['Registrar', 'Teacher', 'Nurse'] as $role) {
            $user = User::whereHas('roles', fn ($q) => $q->where('roles.school_id', $schoolId)->where('roles.name', $role))->orderBy('id')->first();
            if ($user) {
                return $user;
            }
        }

        return User::orderBy('id')->first();
    }

    private function medical($students, User $actor): void
    {
        $first = $students->first();
        $second = $students->get(1) ?? $first;

        if (! MedicalAlert::where('student_id', $first->id)->get()->contains('condition', 'Peanut allergy')) {
            Safety::addAlert($first, [
                'severity' => 'high', 'condition' => 'Peanut allergy', 'instructions_en' => 'Keep the auto-injector in the nurse office. Check snacks.',
                'instructions_ar' => 'احتفظ بجهاز الحقن في مكتب الممرضة. تحقق من الوجبات الخفيفة.', 'medication' => 'Adrenaline auto-injector', 'visible_to' => 'all_staff',
            ], $actor);
        }
        if (! MedicalAlert::where('student_id', $second->id)->get()->contains('condition', 'Asthma')) {
            Safety::addAlert($second, [
                'severity' => 'medium', 'condition' => 'Asthma', 'instructions_en' => 'Inhaler in the bag before sport.', 'visible_to' => 'teachers',
            ], $actor);
        }
        if (! PickupPerson::where('student_id', $first->id)->where('name', 'Demo grandparent')->exists()) {
            Safety::addPickupPerson($first, ['name' => 'Demo grandparent', 'relation' => 'Grandparent', 'phone' => '0500000000'], $actor);
        }
    }

    private function behaviourAndSupport($students, User $actor): void
    {
        $first = $students->first();
        $second = $students->get(1) ?? $first;

        if (! \App\Models\Sis\BehaviourRecord::where('student_id', $first->id)->where('kind', 'commendation')->exists()) {
            Wellbeing::addBehaviour($first, [
                'kind' => 'commendation', 'occurred_on' => Carbon::today()->toDateString(), 'points' => 2,
                'description' => 'Helped a classmate with a new task.',
            ], $actor);
        }
        if (! \App\Models\Sis\SupportPlan::where('student_id', $second->id)->exists()) {
            Wellbeing::saveSupportPlan($second, [
                'needs' => 'Needs short instructions and a visual timetable.',
                'accommodations' => "Extra time on written tasks\nSeat near the front",
                'goals' => "Follow a three-step instruction\nFinish one task in each lesson",
                'schedule' => 'Review every term',
                'review_on' => Carbon::today()->addMonths(3)->toDateString(),
                'outcomes' => null,
            ], $actor);
        }
    }

    private function houses($students, User $actor): void
    {
        $names = [['Falcons', '#1d4ed8'], ['Oryx', '#b45309'], ['Sahara', '#047857']];
        $houses = collect($names)->map(function (array $row, int $i) use ($actor) {
            return House::firstOrCreate(['name' => $row[0]], ['color' => $row[1], 'sort' => $i]);
        });

        foreach ($students->take(9)->values() as $i => $student) {
            $house = $houses[$i % $houses->count()];
            if (! \App\Models\Sis\HouseMember::where('student_id', $student->id)->exists()) {
                Houses::assign($student, $house, $actor);
            }
        }
        foreach ($houses as $i => $house) {
            if (! HousePoint::where('house_id', $house->id)->exists()) {
                Houses::award($house, null, 5 + $i * 3, 'Whole-house assembly points', $actor);
            }
        }
    }

    /** Every Grade 6+ student gets a login. Existing logins keep their password. */
    private function portalLogins($students): void
    {
        foreach ($students as $student) {
            if (! StudentPortal::eligible($student) || StudentAccount::where('student_id', $student->id)->exists()) {
                continue;
            }
            StudentAccount::create([
                'school_id' => $student->school_id, 'student_id' => $student->id,
                'username' => $student->student_no ?: 'S'.$student->id, 'password' => Hash::make(self::PASSWORD), 'enabled' => true,
            ]);
        }
    }

    private function journal($students, User $actor): void
    {
        $child = $students->first();
        if (! $child || JournalEntry::where('student_id', $child->id)->exists()) {
            return;
        }
        $entry = Journal::add($child, [
            'observed_on' => Carbon::today()->subDays(3)->toDateString(), 'milestone' => 'Sharing and turn-taking',
            'observation' => 'Took turns with the blocks and asked a friend to join the game.',
        ], $actor);
        $entry->forceFill(['status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now()])->save();
    }
}
