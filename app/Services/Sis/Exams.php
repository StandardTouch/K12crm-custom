<?php

namespace App\Services\Sis;

use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\ExamEntry;
use App\Models\Sis\ExamInvigilator;
use App\Models\Sis\ExamPaper;
use App\Models\Sis\ExamResult;
use App\Models\Sis\ExamSession;
use App\Models\Sis\Room;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SIS-23: exam sessions (internal or an external board), papers, candidate entries with accommodations,
 * a clash check per candidate, seat allocation per room, invigilators, and result import.
 *
 * Approved results (sis_exam_results.status = approved) are the only final marks. Lane C reads them.
 */
class Exams
{
    public static function saveSession(array $data, ?ExamSession $session = null, ?User $by = null): ExamSession
    {
        Sis::assertEnabled();
        $attrs = [
            'name' => trim($data['name']),
            'kind' => $data['kind'] ?? 'internal',
            'board' => $data['board'] ?? null,
            'starts_on' => Carbon::parse($data['starts_on'])->toDateString(),
            'ends_on' => Carbon::parse($data['ends_on'])->toDateString(),
            'academic_year_id' => $data['academic_year_id'] ?? null,
        ];
        if ($attrs['ends_on'] < $attrs['starts_on']) {
            throw ValidationException::withMessages(['ends_on' => __('sis_exams.errors.dates_order')]);
        }

        return DB::transaction(function () use ($session, $attrs, $by) {
            if ($session) {
                $before = $session->only(array_keys($attrs));
                $session->update($attrs);
                SisAudit::record('exams.session.update', $session, $before, $session->only(array_keys($attrs)), 'ui', $by);

                return $session;
            }
            $session = ExamSession::create($attrs + ['school_id' => Tenant::id()]);
            SisAudit::record('exams.session.create', $session, null, $attrs, 'ui', $by);

            return $session;
        });
    }

    public static function savePaper(ExamSession $session, array $data, ?ExamPaper $paper = null, ?User $by = null): ExamPaper
    {
        Sis::assertEnabled();
        $date = Carbon::parse($data['paper_date'])->toDateString();
        if ($date < $session->starts_on->toDateString() || $date > $session->ends_on->toDateString()) {
            throw ValidationException::withMessages(['paper_date' => __('sis_exams.errors.outside_session')]);
        }
        $rooms = array_values(array_unique(array_map('intval', $data['room_ids'] ?? [])));
        if ($rooms && Room::whereIn('id', $rooms)->count() !== count($rooms)) {
            throw ValidationException::withMessages(['room_ids' => __('sis_exams.errors.unknown_room')]);
        }

        $attrs = [
            'subject_id' => (int) $data['subject_id'],
            'name' => $data['name'] ?? null,
            'paper_code' => isset($data['paper_code']) && $data['paper_code'] !== '' ? strtoupper(trim($data['paper_code'])) : null,
            'paper_date' => $date,
            'starts_at' => $data['starts_at'],
            'duration_minutes' => (int) $data['duration_minutes'],
            'room_ids' => $rooms ?: null,
        ];

        if ($paper) {
            $before = $paper->only(array_keys($attrs));
            $paper->update($attrs);
            SisAudit::record('exams.paper.update', $paper, $before, $paper->only(array_keys($attrs)), 'ui', $by);

            return $paper;
        }

        $paper = ExamPaper::create($attrs + ['school_id' => Tenant::id(), 'session_id' => $session->id]);
        SisAudit::record('exams.paper.create', $paper, null, $attrs, 'ui', $by);

        return $paper;
    }

    /** Adds every student in a class group who is on the roll on the paper's date. Returns how many were added. */
    public static function addFromClassGroup(ExamPaper $paper, ClassGroup $group, ?User $by = null): int
    {
        Sis::assertEnabled();
        $ids = ClassGroupMember::where('class_group_id', $group->id)->onDate($paper->paper_date->toDateString())->pluck('student_id')->all();

        return self::addStudents($paper, $ids, $by);
    }

    /** Adds students as candidates of a paper. Candidates already entered are skipped. Returns how many were added. */
    public static function addStudents(ExamPaper $paper, array $studentIds, ?User $by = null): int
    {
        Sis::assertEnabled();
        $ids = Student::whereIn('id', array_map('intval', $studentIds))->pluck('id')->all();
        $added = 0;

        DB::transaction(function () use ($paper, $ids, &$added, $by) {
            $existing = ExamEntry::where('paper_id', $paper->id)->pluck('student_id')->all();
            foreach (array_diff($ids, $existing) as $studentId) {
                ExamEntry::create([
                    'school_id' => $paper->school_id, 'session_id' => $paper->session_id, 'paper_id' => $paper->id,
                    'student_id' => $studentId, 'candidate_no' => self::candidateNo($paper->session_id, $studentId),
                ]);
                $added++;
            }
            if ($added) {
                SisAudit::record('exams.entries.added', $paper, null, ['count' => $added], 'ui', $by);
            }
        });

        return $added;
    }

    /**
     * Sets accommodations and the candidate number. A student keeps one candidate number across all papers of
     * a session, so a number change applies to every entry of that student in the session.
     *
     * @param  array{extra_time_pct?: int, separate_room?: bool, reader?: bool, scribe?: bool}  $accommodations
     */
    public static function updateEntry(ExamEntry $entry, array $accommodations, ?string $candidateNo = null, ?User $by = null): ExamEntry
    {
        Sis::assertEnabled();
        $clean = [
            'extra_time_pct' => max(0, min(100, (int) ($accommodations['extra_time_pct'] ?? 0))),
            'separate_room' => (bool) ($accommodations['separate_room'] ?? false),
            'reader' => (bool) ($accommodations['reader'] ?? false),
            'scribe' => (bool) ($accommodations['scribe'] ?? false),
        ];
        $before = ['accommodations' => $entry->accommodations, 'candidate_no' => $entry->candidate_no];

        return DB::transaction(function () use ($entry, $clean, $candidateNo, $before, $by) {
            $entry->update(['accommodations' => $clean]);
            if ($candidateNo !== null && $candidateNo !== '') {
                ExamEntry::where('session_id', $entry->session_id)->where('student_id', $entry->student_id)
                    ->update(['candidate_no' => trim($candidateNo)]);
            }
            SisAudit::record('exams.entry.update', $entry, $before, ['accommodations' => $clean, 'candidate_no' => $entry->fresh()->candidate_no], 'ui', $by);

            return $entry->fresh();
        });
    }

    public static function removeEntry(ExamEntry $entry, ?User $by = null): void
    {
        Sis::assertEnabled();
        SisAudit::record('exams.entry.remove', $entry, ['student_id' => $entry->student_id], null, 'ui', $by);
        $entry->delete();
    }

    /**
     * Candidates who sit two papers at overlapping times on the same day. Each item lists the student and the papers.
     *
     * @return list<array{student_id: int, student: string, date: string, papers: list<string>}>
     */
    public static function clashes(ExamSession $session): array
    {
        Sis::assertEnabled();
        $entries = ExamEntry::with(['paper', 'student:id,first_name,last_name'])
            ->where('session_id', $session->id)->get()
            ->groupBy('student_id');

        $out = [];
        foreach ($entries as $studentId => $rows) {
            $rows = $rows->values()->all();
            $n = count($rows);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $a = $rows[$i]->paper;
                    $b = $rows[$j]->paper;
                    if ($a->paper_date->toDateString() !== $b->paper_date->toDateString()) {
                        continue;
                    }
                    if (self::window($a)[0] < self::window($b)[1] && self::window($b)[0] < self::window($a)[1]) {
                        $out[] = [
                            'student_id' => (int) $studentId,
                            'student' => $rows[$i]->student?->fullName(),
                            'date' => $a->paper_date->toDateString(),
                            'papers' => [self::label($a), self::label($b)],
                        ];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Auto-assigns seats for a paper, room by room in the order of its room list, by candidate number.
     * Running it again starts from scratch. Throws when the rooms do not hold every candidate.
     */
    public static function allocateSeats(ExamPaper $paper, ?User $by = null): int
    {
        Sis::assertEnabled();
        $roomIds = array_map('intval', $paper->room_ids ?? []);
        $rooms = Room::whereIn('id', $roomIds)->get()->keyBy('id');
        $entries = ExamEntry::where('paper_id', $paper->id)->orderBy('candidate_no')->orderBy('id')->get();

        return DB::transaction(function () use ($paper, $roomIds, $rooms, $entries, $by) {
            ExamEntry::where('paper_id', $paper->id)->update(['room_id' => null, 'seat_no' => null]);
            $seated = 0;
            $queue = $entries->values()->all();
            foreach ($roomIds as $roomId) {
                $capacity = $rooms[$roomId]->capacity ?? PHP_INT_MAX;
                for ($seat = 1; $seat <= $capacity && $queue; $seat++) {
                    $entry = array_shift($queue);
                    $entry->update(['room_id' => $roomId, 'seat_no' => $seat]);
                    $seated++;
                }
            }
            if ($queue) {
                throw new SisRuleException(__('sis_exams.errors.not_enough_seats', ['count' => count($queue)]));
            }
            SisAudit::record('exams.seats.allocated', $paper, null, ['seated' => $seated], 'ui', $by);

            return $seated;
        });
    }

    /**
     * The seating plan: one block per room with its candidates in seat order.
     *
     * @return list<array{room_id: ?int, room: ?string, capacity: ?int, seats: list<array<string, mixed>>}>
     */
    public static function seating(ExamPaper $paper): array
    {
        $rooms = Room::whereIn('id', $paper->room_ids ?? [])->get()->keyBy('id');
        $entries = ExamEntry::with('student:id,first_name,last_name,student_no')->where('paper_id', $paper->id)
            ->orderBy('seat_no')->get()->groupBy(fn (ExamEntry $e) => $e->room_id ?? 0);

        $blocks = [];
        foreach (array_map('intval', $paper->room_ids ?? []) as $roomId) {
            $blocks[] = self::block($rooms, $entries, $roomId);
        }
        if ($entries->has(0)) {
            $blocks[] = self::block($rooms, $entries, 0);
        }

        return $blocks;
    }

    public static function assignInvigilator(ExamPaper $paper, ?int $roomId, User $user, ?User $by = null): ExamInvigilator
    {
        Sis::assertEnabled();

        return DB::transaction(function () use ($paper, $roomId, $user, $by) {
            $row = ExamInvigilator::firstOrCreate(
                ['paper_id' => $paper->id, 'room_id' => $roomId, 'user_id' => $user->id],
                ['school_id' => $paper->school_id]
            );
            SisAudit::record('exams.invigilator.add', $paper, null, ['user_id' => $user->id, 'room_id' => $roomId], 'ui', $by);

            return $row;
        });
    }

    public static function removeInvigilator(ExamInvigilator $row, ?User $by = null): void
    {
        Sis::assertEnabled();
        SisAudit::record('exams.invigilator.remove', $row, ['user_id' => $row->user_id, 'room_id' => $row->room_id], null, 'ui', $by);
        $row->delete();
    }

    /**
     * Reads a results CSV with the columns candidate_no, paper (paper code or name), grade, mark (header row,
     * any order). Rows are imported with status "imported". Returns counts and the errors by line.
     *
     * @return array{imported: int, errors: list<array{line: int, error: string}>}
     */
    public static function importResults(ExamSession $session, string $contents, ?User $by = null): array
    {
        Sis::assertEnabled();
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', trim($contents)), fn ($l) => trim($l) !== ''));
        $table = array_map('str_getcsv', $lines);
        $index = array_map(fn ($c) => strtolower(trim($c)), $table[0] ?? []);
        if (! in_array('candidate_no', $index, true)) {
            $index = ['candidate_no', 'paper', 'grade', 'mark'];
        } else {
            array_shift($table);
        }

        $papers = $session->papers()->get();
        $entries = ExamEntry::where('session_id', $session->id)->get()->keyBy(fn (ExamEntry $e) => $e->candidate_no.'|'.$e->paper_id);
        $imported = 0;
        $errors = [];

        DB::transaction(function () use ($session, $table, $index, $papers, $entries, &$imported, &$errors, $by) {
            foreach ($table as $i => $cells) {
                $cell = fn (string $name) => ($pos = array_search($name, $index, true)) !== false ? trim((string) ($cells[$pos] ?? '')) : '';
                $line = $i + 2;
                $candidate = $cell('candidate_no');
                $paper = $papers->first(fn (ExamPaper $p) => strcasecmp((string) $p->paper_code, $cell('paper')) === 0 || strcasecmp((string) $p->name, $cell('paper')) === 0);
                if (! $paper) {
                    $errors[] = ['line' => $line, 'error' => __('sis_exams.errors.unknown_paper')];

                    continue;
                }
                $entry = $entries[$candidate.'|'.$paper->id] ?? null;
                if (! $entry) {
                    $errors[] = ['line' => $line, 'error' => __('sis_exams.errors.unknown_candidate')];

                    continue;
                }
                $mark = $cell('mark');
                if ($mark !== '' && ! is_numeric($mark)) {
                    $errors[] = ['line' => $line, 'error' => __('sis_exams.errors.bad_mark')];

                    continue;
                }
                ExamResult::updateOrCreate(
                    ['paper_id' => $paper->id, 'student_id' => $entry->student_id],
                    [
                        'school_id' => $session->school_id, 'candidate_no' => $candidate,
                        'grade' => $cell('grade') !== '' ? $cell('grade') : null,
                        'mark' => $mark !== '' ? (float) $mark : null,
                        'status' => 'imported', 'imported_at' => now(),
                    ]
                );
                $imported++;
            }
            SisAudit::record('exams.results.imported', $session, null, ['rows' => $imported, 'errors' => count($errors)], 'import', $by);
        });

        return ['imported' => $imported, 'errors' => $errors];
    }

    /** Approves every imported result of a session. Returns how many rows were approved. */
    public static function approveResults(ExamSession $session, ?User $by = null): int
    {
        Sis::assertEnabled();
        $count = ExamResult::whereIn('paper_id', $session->papers()->pluck('id'))->where('status', 'imported')
            ->update(['status' => 'approved', 'approved_by' => $by?->id, 'approved_at' => now()]);
        SisAudit::record('exams.results.approved', $session, null, ['rows' => $count], 'ui', $by);

        return $count;
    }

    /** Candidate number shared by all of a student's papers in a session. Sequential, four digits. */
    private static function candidateNo(int $sessionId, int $studentId): string
    {
        $existing = ExamEntry::where('session_id', $sessionId)->where('student_id', $studentId)->whereNotNull('candidate_no')->value('candidate_no');
        if ($existing) {
            return $existing;
        }
        $max = ExamEntry::where('session_id', $sessionId)->whereNotNull('candidate_no')->pluck('candidate_no')
            ->map(fn ($c) => (int) preg_replace('/\D/', '', (string) $c))->max() ?? 0;

        return str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Minutes since midnight of the paper's start and end, on its date. */
    private static function window(ExamPaper $paper): array
    {
        [$h, $m] = array_map('intval', explode(':', substr((string) $paper->starts_at, 0, 5)));
        $start = $h * 60 + $m;

        return [$start, $start + (int) $paper->duration_minutes];
    }

    private static function label(ExamPaper $paper): string
    {
        return $paper->name ?: ($paper->paper_code ?: 'Paper '.$paper->id);
    }

    /** @return array<string, mixed> */
    private static function block($rooms, $entries, int $roomId): array
    {
        $room = $rooms[$roomId] ?? null;

        return [
            'room_id' => $roomId ?: null,
            'room' => $room?->name ?? __('sis_exams.no_room'),
            'capacity' => $room?->capacity,
            'seats' => ($entries[$roomId] ?? collect())->map(fn (ExamEntry $e) => [
                'seat_no' => $e->seat_no,
                'candidate_no' => $e->candidate_no,
                'name' => $e->student?->fullName(),
                'student_no' => $e->student?->student_no,
                'extra_time_pct' => $e->accommodations['extra_time_pct'] ?? 0,
                'separate_room' => (bool) ($e->accommodations['separate_room'] ?? false),
            ])->values()->all(),
        ];
    }
}
