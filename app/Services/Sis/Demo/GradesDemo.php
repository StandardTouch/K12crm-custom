<?php

namespace App\Services\Sis\Demo;

use App\Models\School;
use App\Models\Section;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\Assessment;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\IssuedDocument;
use App\Models\Sis\ReportCard;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\TermResult;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Gradebook;
use App\Services\Sis\IssuedDocuments;
use App\Services\Sis\ReportCards;
use App\Services\Sis\ReportTemplates;
use App\Services\Sis\Sis;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/**
 * Demo gradebook and reports (order 50). Idempotent.
 *  - The first two class groups of the year get a quiz and an exam for the first grading period, with scores for
 *    every member, and their term marks computed. Their teacher enters the scores.
 *  - One section gets draft report cards for the period, a homeroom comment each, and goes through review,
 *    approval and publishing, so the family view has something to show.
 *  - The first student of that section gets one transcript.
 * Each part is skipped when its rows already exist, and skipped quietly when the people or classes it needs are missing.
 */
class GradesDemo implements SisDemoPart
{
    public function order(): int
    {
        return 50;
    }

    public function load(School $school): void
    {
        $year = Sis::currentYear();
        if (! $year) {
            return;
        }
        $period = GradingPeriod::whereHas('term', fn ($q) => $q->where('academic_year_id', $year->id))->orderBy('starts_on')->first();
        if (! $period) {
            return;
        }

        ReportTemplates::ensureDefaults();
        ClassGroup::where('academic_year_id', $year->id)->orderBy('id')->limit(2)->get()
            ->each(fn (ClassGroup $group) => $this->scores($group, $period));
        $this->reports($year, $period);
    }

    private function scores(ClassGroup $group, GradingPeriod $period): void
    {
        if (Assessment::where('class_group_id', $group->id)->where('grading_period_id', $period->id)->exists()) {
            return;
        }
        $teacher = $this->user(StaffAssignment::where('class_group_id', $group->id)->value('user_id'));
        if (! $teacher) {
            return;
        }

        $quiz = Gradebook::createAssessment($group, $period, ['name' => 'Quiz 1', 'category' => 'Quiz', 'weight' => 40, 'max_score' => 20], $teacher);
        $exam = Gradebook::createAssessment($group, $period, ['name' => 'Midterm', 'category' => 'Exam', 'weight' => 60, 'max_score' => 100], $teacher);
        $quiz->forceFill(['is_demo' => true])->save();
        $exam->forceFill(['is_demo' => true])->save();

        $members = ClassGroupMember::where('class_group_id', $group->id)->onDate(Carbon::today()->toDateString())->orderBy('id')->get();
        $quizRows = [];
        $examRows = [];
        foreach ($members as $i => $member) {
            // Deterministic spread of marks, with one student missing a quiz and one absent from the exam.
            $quizRows[] = $i === 2
                ? ['student_id' => $member->student_id, 'status' => 'missing']
                : ['student_id' => $member->student_id, 'status' => 'scored', 'score' => 9 + (($i * 5) % 12)];
            $examRows[] = $i === 1
                ? ['student_id' => $member->student_id, 'status' => 'absent']
                : ['student_id' => $member->student_id, 'status' => 'scored', 'score' => 45 + (($i * 17) % 50)];
        }
        if ($quizRows) {
            Gradebook::saveScores($quiz, $quizRows, $teacher);
            Gradebook::saveScores($exam, $examRows, $teacher);
        }
        TermResult::where('class_group_id', $group->id)->where('grading_period_id', $period->id)->update(['is_demo' => true]);
    }

    private function reports(AcademicYear $year, GradingPeriod $period): void
    {
        if (ReportCard::where('grading_period_id', $period->id)->where('is_demo', true)->exists()) {
            return;
        }
        $teacher = $this->role('Teacher');
        $head = $this->role('Head of department');
        $registrar = $this->role('Registrar') ?? $head;
        if (! $teacher || ! $head || ! $registrar) {
            return;
        }

        $section = Section::where('academic_year_id', $year->id)->orderBy('id')->get()
            ->first(fn (Section $s) => SectionPlacement::onDate($period->ends_on->toDateString())->where('section_id', $s->id)->exists());
        if (! $section) {
            return;
        }

        ReportCards::generate($period, $section, $registrar);
        $cards = ReportCard::where('section_id', $section->id)->where('grading_period_id', $period->id)->get();
        ReportCard::whereIn('id', $cards->pluck('id'))->update(['is_demo' => true]);

        foreach ($cards as $card) {
            $name = $card->student?->first_name ?? 'Student';
            ReportCards::saveComment($card, null, [
                'body_en' => $name.' is settling in well and takes part in class.',
                'body_ar' => 'يندمج '.$name.' في الفصل بشكل جيد ويشارك فيه.',
                'effort' => 'good',
            ], $teacher);
        }

        ReportCards::transition($cards->all(), 'review', $teacher);
        ReportCards::transition(ReportCard::whereIn('id', $cards->pluck('id'))->get()->all(), 'approved', $head);
        ReportCards::transition(ReportCard::whereIn('id', $cards->pluck('id'))->get()->all(), 'published', $registrar);

        $first = Student::find($cards->first()?->student_id);
        if ($first && ! IssuedDocument::where('student_id', $first->id)->where('is_demo', true)->exists()) {
            $document = IssuedDocuments::issueTranscript($first, $registrar);
            $document->forceFill(['is_demo' => true])->save();
        }
    }

    private function role(string $name): ?User
    {
        return User::whereHas('roles', fn ($q) => $q->where('roles.school_id', Tenant::id())->where('roles.name', $name))->orderBy('id')->first();
    }

    private function user(?int $id): ?User
    {
        return $id ? User::find($id) : null;
    }
}
