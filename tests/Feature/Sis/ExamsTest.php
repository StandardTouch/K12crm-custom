<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';
require_once __DIR__.'/../../Support/SisLaneATimetableHelpers.php';

use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\ExamEntry;
use App\Models\Sis\ExamPaper;
use App\Models\Sis\ExamResult;
use App\Models\Sis\ExamSession;
use App\Models\Sis\Room;
use App\Services\Sis\Exams;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\Structure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Phase 5 (SIS-23): exam sessions, papers, candidates, clashes, seating, invigilators and results. */

/** A session over Dec 2026 with two rooms and a subject, plus a class group of three placed students. */
function exWorld(string $slug): array
{
    $w = ttWorld($slug);
    $session = inSchool($w['school'], fn () => Exams::saveSession([
        'name' => 'Mid-year', 'kind' => 'internal', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-18',
    ]));
    $students = inSchool($w['school'], function () use ($w) {
        $family = s1Family($w['school'], 'Exam family', '0505556677')[0];
        $ids = [];
        foreach (['Ahmed', 'Basma', 'Clara'] as $name) {
            $ids[] = s1Child($w['school'], $family, $name, 'Exam')->id;
        }
        foreach ($ids as $id) {
            ClassGroupMember::create(['school_id' => $w['school']->id, 'class_group_id' => $w['maths']->id, 'student_id' => $id, 'starts_on' => '2026-09-01']);
        }

        return $ids;
    });
    $subject = inSchool($w['school'], fn () => Structure::saveSubject(['code' => 'EXM', 'name_en' => 'Exam subject']));

    return $w + ['session' => $session, 'students' => $students, 'subject' => $subject];
}

function exPaper(array $w, string $date, string $start, int $minutes, array $rooms = [], string $name = 'Paper', string $code = 'P1'): ExamPaper
{
    return inSchool($w['school'], fn () => Exams::savePaper($w['session'], [
        'subject_id' => $w['subject']->id, 'name' => $name, 'paper_code' => $code, 'paper_date' => $date,
        'starts_at' => $start, 'duration_minutes' => $minutes, 'room_ids' => $rooms,
    ]));
}

it('keeps paper dates inside the session and rejects a session that ends before it starts', function () {
    $w = exWorld('ex-dates');

    inSchool($w['school'], function () use ($w) {
        expect(fn () => Exams::savePaper($w['session'], ['subject_id' => $w['subject']->id, 'paper_date' => '2026-12-30', 'starts_at' => '09:00', 'duration_minutes' => 60]))
            ->toThrow(ValidationException::class);
        expect(fn () => Exams::saveSession(['name' => 'Bad', 'starts_on' => '2026-12-18', 'ends_on' => '2026-12-14']))
            ->toThrow(ValidationException::class);
    });
});

it('adds a class as candidates once, and keeps one candidate number per student across papers', function () {
    $w = exWorld('ex-candidates');
    $first = exPaper($w, '2026-12-14', '09:00', 90, [], 'Paper 1', 'P1');
    $second = exPaper($w, '2026-12-16', '09:00', 90, [], 'Paper 2', 'P2');

    inSchool($w['school'], function () use ($w, $first, $second) {
        expect(Exams::addFromClassGroup($first, $w['maths']))->toBe(3)
            ->and(Exams::addFromClassGroup($first, $w['maths']))->toBe(0);
        Exams::addFromClassGroup($second, $w['maths']);

        $numbers = ExamEntry::where('student_id', $w['students'][0])->pluck('candidate_no')->unique()->all();
        expect($numbers)->toHaveCount(1)->and($numbers[0])->toBe('0001');
        expect(ExamEntry::where('session_id', $w['session']->id)->distinct('candidate_no')->count('candidate_no'))->toBe(3);
    });
});

it('reports a candidate who sits two papers at overlapping times, and not when they do not overlap', function () {
    $w = exWorld('ex-clash');
    $a = exPaper($w, '2026-12-14', '09:00', 120, [], 'Maths paper', 'M1');
    $b = exPaper($w, '2026-12-14', '10:30', 60, [], 'Science paper', 'S1');
    $c = exPaper($w, '2026-12-15', '09:00', 60, [], 'Arabic paper', 'A1');

    inSchool($w['school'], function () use ($w, $a, $b, $c) {
        Exams::addStudents($a, [$w['students'][0]]);
        Exams::addStudents($b, [$w['students'][0]]);
        expect(Exams::clashes($w['session']))->toHaveCount(1);
        expect(Exams::clashes($w['session'])[0]['papers'])->toBe(['Maths paper', 'Science paper']);

        // Move one to another day, and the clash goes.
        Exams::addStudents($c, [$w['students'][0]]);
        $b->update(['paper_date' => '2026-12-15', 'starts_at' => '12:00']);
        expect(Exams::clashes($w['session']->fresh()))->toBe([]);
    });
});

it('updates accommodations, applies a candidate number to every paper of the student, and removes an entry', function () {
    $w = exWorld('ex-acc');
    $paper = exPaper($w, '2026-12-14', '09:00', 90);
    $other = exPaper($w, '2026-12-15', '09:00', 90, [], 'Paper 2', 'P2');

    inSchool($w['school'], function () use ($w, $paper, $other) {
        Exams::addStudents($paper, [$w['students'][0]]);
        Exams::addStudents($other, [$w['students'][0]]);
        $entry = ExamEntry::where('paper_id', $paper->id)->first();

        $updated = Exams::updateEntry($entry, ['extra_time_pct' => 250, 'separate_room' => true, 'reader' => 1], '9001');
        expect($updated->accommodations['extra_time_pct'])->toBe(100)
            ->and($updated->accommodations['separate_room'])->toBeTrue()
            ->and(ExamEntry::where('student_id', $w['students'][0])->pluck('candidate_no')->unique()->all())->toBe(['9001']);

        Exams::removeEntry($updated);
        expect(ExamEntry::where('paper_id', $paper->id)->count())->toBe(0);
    });
});

it('auto-assigns seats room by room, prints a seating block per room, and refuses too few seats', function () {
    $w = exWorld('ex-seats');
    $roomSmall = inSchool($w['school'], fn () => Room::create(['campus_id' => $w['campus']->id, 'name' => 'Hall 1', 'capacity' => 2]));
    $roomBig = inSchool($w['school'], fn () => Room::create(['campus_id' => $w['campus']->id, 'name' => 'Hall 2', 'capacity' => 5]));
    $paper = exPaper($w, '2026-12-14', '09:00', 90, [$roomSmall->id, $roomBig->id]);

    inSchool($w['school'], function () use ($w, $paper, $roomSmall, $roomBig) {
        Exams::addFromClassGroup($paper, $w['maths']);
        expect(Exams::allocateSeats($paper))->toBe(3);

        $blocks = Exams::seating($paper);
        expect($blocks[0]['room'])->toBe('Hall 1')
            ->and($blocks[0]['seats'])->toHaveCount(2)
            ->and($blocks[1]['room'])->toBe('Hall 2')
            ->and($blocks[1]['seats'])->toHaveCount(1)
            ->and($blocks[0]['seats'][0]['seat_no'])->toBe(1);

        $paper->update(['room_ids' => [$roomSmall->id]]);
        expect(fn () => Exams::allocateSeats($paper->fresh()))->toThrow(SisRuleException::class);
    });
});

it('imports results from CSV by candidate number and paper, reports bad rows, and approves them', function () {
    $w = exWorld('ex-results');
    $paper = exPaper($w, '2026-12-14', '09:00', 90, [], 'Maths paper', 'M1');

    inSchool($w['school'], function () use ($w, $paper) {
        Exams::addFromClassGroup($paper, $w['maths']);
        $candidate = ExamEntry::where('student_id', $w['students'][0])->value('candidate_no');
        $other = ExamEntry::where('student_id', $w['students'][1])->value('candidate_no');

        $csv = "candidate_no,paper,grade,mark\n{$candidate},M1,A,88.5\n{$other},M1,,abc\n9999,M1,B,70\n{$other},Nope,A,50\n";
        $result = Exams::importResults($w['session'], $csv);

        expect($result['imported'])->toBe(1)
            ->and($result['errors'])->toHaveCount(3);
        expect(ExamResult::where('status', 'imported')->count())->toBe(1);

        // A re-import of the same row updates it instead of duplicating.
        Exams::importResults($w['session'], "candidate_no,paper,grade,mark\n{$candidate},M1,A+,91\n");
        expect(ExamResult::count())->toBe(1)->and((float) ExamResult::value('mark'))->toBe(91.0);

        expect(Exams::approveResults($w['session']->fresh()))->toBe(1);
        expect(ExamResult::value('status'))->toBe('approved');
    });
});

it('assigns invigilators to a paper and to a room, and removes them', function () {
    $w = exWorld('ex-invig');
    $roomA = inSchool($w['school'], fn () => Room::create(['campus_id' => $w['campus']->id, 'name' => 'Hall A', 'capacity' => 10]));
    $paper = exPaper($w, '2026-12-14', '09:00', 90, [$roomA->id]);

    inSchool($w['school'], function () use ($w, $paper, $roomA) {
        $row = Exams::assignInvigilator($paper, $roomA->id, $w['teacherA']);
        Exams::assignInvigilator($paper, null, $w['teacherB']);
        expect($paper->invigilators()->count())->toBe(2);

        Exams::removeInvigilator($row);
        expect($paper->invigilators()->count())->toBe(1);
    });
});

it('serves the exams screen and seating plan to a principal, lets an administrator write, and refuses a teacher from writing', function () {
    $w = exWorld('ex-http');
    $paper = exPaper($w, '2026-12-14', '09:00', 90);
    $principal = staffIn($w['school'], 'Principal', 'ex-principal@x.test');
    $admin = staffIn($w['school'], 'School administrator', 'ex-admin@x.test');

    $this->actingAs($principal)->withSession(['school_id' => $w['school']->id])
        ->get('/sis/exams?session='.$w['session']->id.'&paper='.$paper->id)->assertOk();
    $this->actingAs($principal)->withSession(['school_id' => $w['school']->id])
        ->get('/sis/exams/papers/'.$paper->id.'/seating')->assertOk();
    $this->actingAs($w['teacherA'])->withSession(['school_id' => $w['school']->id])
        ->get('/sis/exams')->assertOk();
    $this->actingAs($w['teacherA'])->withSession(['school_id' => $w['school']->id])
        ->post('/sis/exams/sessions', ['name' => 'Nope', 'kind' => 'internal', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-15'])
        ->assertForbidden();
    $this->actingAs($principal)->withSession(['school_id' => $w['school']->id])
        ->post('/sis/exams/sessions', ['name' => 'Nope', 'kind' => 'internal', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-15'])
        ->assertForbidden();
    $this->actingAs($admin)->withSession(['school_id' => $w['school']->id])
        ->post('/sis/exams/sessions', ['name' => 'Second session', 'kind' => 'external', 'board' => 'Pearson', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-15'])
        ->assertRedirect();
    expect(inSchool($w['school'], fn () => ExamSession::where('board', 'Pearson')->count()))->toBe(1);

    $off = s1School('ex-http-off', false);
    $this->actingAs(staffIn($off, 'Principal'))->withSession(['school_id' => $off->id])
        ->get('/sis/exams')->assertNotFound();
});
