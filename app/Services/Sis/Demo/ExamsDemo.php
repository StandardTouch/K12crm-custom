<?php

namespace App\Services\Sis\Demo;

use App\Models\School;
use App\Models\Sis\ExamSession;
use App\Models\Sis\Room;
use App\Models\Sis\Subject;
use App\Models\Student;
use App\Services\Sis\Exams;
use App\Services\Sis\Sis;
use App\Services\Sis\SisRuleException;
use Illuminate\Support\Carbon;

/**
 * Demo exams (order 31): one internal mid-year session with two papers in the demo rooms and some demo students as
 * candidates. Idempotent: the session is only created once.
 */
class ExamsDemo implements SisDemoPart
{
    private const SESSION = 'Mid-year assessment (demo)';

    public function order(): int
    {
        return 31;
    }

    public function load(School $school): void
    {
        $year = Sis::currentYear();
        if (! $year || ExamSession::where('name', self::SESSION)->where('is_demo', true)->exists()) {
            return;
        }

        $subjects = Subject::where('is_demo', true)->orderBy('code')->limit(2)->get();
        if ($subjects->isEmpty()) {
            return;
        }

        $start = Carbon::parse($year->starts_on)->addDays(90);
        $session = Exams::saveSession([
            'name' => self::SESSION, 'kind' => 'internal', 'starts_on' => $start->toDateString(),
            'ends_on' => $start->copy()->addDays(6)->toDateString(), 'academic_year_id' => $year->id,
        ]);
        $session->update(['is_demo' => true]);

        $rooms = Room::where('is_demo', true)->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $candidates = Student::where('is_demo', true)->orderBy('id')->limit(20)->pluck('id')->all();

        foreach ($subjects as $index => $subject) {
            try {
                $paper = Exams::savePaper($session, [
                    'subject_id' => $subject->id, 'name' => $subject->name_en.' paper', 'paper_code' => $subject->code.'1',
                    'paper_date' => $start->copy()->addDays($index)->toDateString(), 'starts_at' => '09:00',
                    'duration_minutes' => 90, 'room_ids' => $rooms,
                ]);
                $paper->update(['is_demo' => true]);
                Exams::addStudents($paper, $candidates);
            } catch (SisRuleException) {
                // Skip a paper that does not fit the session dates; the rest of the demo still loads.
            }
        }
    }
}
