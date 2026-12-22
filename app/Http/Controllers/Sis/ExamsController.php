<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ExamEntry;
use App\Models\Sis\ExamInvigilator;
use App\Models\Sis\ExamPaper;
use App\Models\Sis\ExamSession;
use App\Models\Sis\Room;
use App\Models\Sis\Subject;
use App\Models\Sis\ExamResult;
use App\Models\User;
use App\Services\Sis\Exams;
use App\Services\Sis\Sis;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\Structure;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Exams: sessions, papers, candidates and accommodations, seating, invigilators and results. */
class ExamsController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_exams.view');
        Sis::assertEnabled();

        $sessions = ExamSession::withCount(['papers', 'entries'])->orderByDesc('starts_on')->get();
        $session = $request->query('session') ? ExamSession::find($request->query('session')) : $sessions->first();
        $canEdit = (bool) auth('web')->user()?->can('sis_exams.edit');

        $payload = [
            'sessions' => $sessions->map(fn (ExamSession $s) => $this->sessionRow($s))->values(),
            'session' => $session ? $this->sessionRow($session) : null,
            'canEdit' => $canEdit,
            'canApprove' => (bool) auth('web')->user()?->can('sis_exams.approve'),
            'subjects' => Subject::orderBy('code')->get(['id', 'code', 'name_en', 'name_ar'])->map(fn ($s) => ['id' => $s->id, 'label' => $s->code.' '.$s->displayName()])->values(),
            'rooms' => Room::with('campus:id,name')->orderBy('name')->get()->map(fn (Room $r) => [
                'id' => $r->id, 'label' => $r->name, 'capacity' => $r->capacity, 'campus' => $r->campus?->name,
            ])->values(),
            'staff' => Structure::staffOptions()->map(fn (User $u) => ['id' => $u->id, 'label' => $u->name])->values(),
            'years' => AcademicYear::orderByDesc('starts_on')->get(['id', 'name'])->values(),
        ];

        if ($session) {
            $payload['papers'] = $this->papers($session);
            $payload['clashes'] = Exams::clashes($session);
            $payload['classGroups'] = ClassGroup::with('course.subject:id,name_en,name_ar')->orderBy('name')->get()
                ->map(fn (ClassGroup $g) => ['id' => $g->id, 'label' => $g->name])->values();
            $paper = $request->query('paper') ? $session->papers()->find($request->query('paper')) : $session->papers()->first();
            $payload['paperId'] = $paper?->id;
            $payload['candidates'] = $paper ? $this->candidates($paper) : [];
            $payload['results'] = $this->resultCounts($session);
        }

        return Inertia::render('Sis/Exams/Index', $payload);
    }

    public function storeSession(Request $request)
    {
        $this->must('sis_exams.edit');
        Exams::saveSession($this->sessionData($request), null, auth('web')->user());

        return $this->ok(__('sis_exams.saved'));
    }

    public function updateSession(Request $request)
    {
        $this->must('sis_exams.edit');
        Exams::saveSession($this->sessionData($request), ExamSession::findOrFail($request->route('session')), auth('web')->user());

        return $this->ok(__('sis_exams.saved'));
    }

    public function storePaper(Request $request)
    {
        $this->must('sis_exams.edit');
        $session = ExamSession::findOrFail($request->route('session'));
        Exams::savePaper($session, $this->paperData($request), null, auth('web')->user());

        return $this->ok(__('sis_exams.paper_saved'));
    }

    public function updatePaper(Request $request)
    {
        $this->must('sis_exams.edit');
        $paper = ExamPaper::with('session')->findOrFail($request->route('paper'));
        Exams::savePaper($paper->session, $this->paperData($request), $paper, auth('web')->user());

        return $this->ok(__('sis_exams.paper_saved'));
    }

    public function addCandidates(Request $request)
    {
        $this->must('sis_exams.edit');
        $data = $request->validate([
            'class_group_id' => ['nullable', 'integer'],
            'student_ids' => ['nullable', 'array', 'max:500'],
            'student_ids.*' => ['integer'],
        ]);
        $paper = ExamPaper::findOrFail($request->route('paper'));
        $by = auth('web')->user();

        if (! empty($data['class_group_id'])) {
            $added = Exams::addFromClassGroup($paper, ClassGroup::findOrFail($data['class_group_id']), $by);
        } else {
            $added = Exams::addStudents($paper, $data['student_ids'] ?? [], $by);
        }

        return $this->ok(__('sis_exams.candidates_added', ['count' => $added]));
    }

    public function updateEntry(Request $request)
    {
        $this->must('sis_exams.edit');
        $data = $request->validate([
            'extra_time_pct' => ['nullable', 'integer', 'between:0,100'],
            'separate_room' => ['boolean'],
            'reader' => ['boolean'],
            'scribe' => ['boolean'],
            'candidate_no' => ['nullable', 'string', 'max:30'],
        ]);
        Exams::updateEntry(ExamEntry::findOrFail($request->route('entry')), $data, $data['candidate_no'] ?? null, auth('web')->user());

        return $this->ok(__('sis_exams.saved'));
    }

    public function destroyEntry(Request $request)
    {
        $this->must('sis_exams.edit');
        Exams::removeEntry(ExamEntry::findOrFail($request->route('entry')), auth('web')->user());

        return $this->ok(__('sis_exams.candidate_removed'));
    }

    public function seat(Request $request)
    {
        $this->must('sis_exams.edit');
        $paper = ExamPaper::findOrFail($request->route('paper'));

        try {
            $count = Exams::allocateSeats($paper, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['seats' => $e->getMessage()]);
        }

        return $this->ok(__('sis_exams.seated', ['count' => $count]));
    }

    public function seating(Request $request)
    {
        $this->must('sis_exams.view');
        $paper = ExamPaper::with('session')->findOrFail($request->route('paper'));

        return Inertia::render('Sis/Exams/Seating', [
            'paper' => [
                'id' => $paper->id, 'name' => $paper->name ?: $paper->paper_code, 'session' => $paper->session?->name,
                'date' => $paper->paper_date->toDateString(), 'starts_at' => substr((string) $paper->starts_at, 0, 5),
                'duration' => $paper->duration_minutes,
            ],
            'blocks' => Exams::seating($paper),
        ]);
    }

    public function storeInvigilator(Request $request)
    {
        $this->must('sis_exams.edit');
        $paper = ExamPaper::findOrFail($request->route('paper'));
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in(Structure::staffOptions()->pluck('id')->all())],
            'room_id' => ['nullable', 'integer', Rule::in(array_map('intval', $paper->room_ids ?? []))],
        ]);
        Exams::assignInvigilator($paper, $data['room_id'] ?? null, User::findOrFail($data['user_id']), auth('web')->user());

        return $this->ok(__('sis_exams.invigilator_saved'));
    }

    public function destroyInvigilator(Request $request)
    {
        $this->must('sis_exams.edit');
        Exams::removeInvigilator(ExamInvigilator::findOrFail($request->route('row')), auth('web')->user());

        return $this->ok(__('sis_exams.invigilator_removed'));
    }

    public function importResults(Request $request)
    {
        $this->must('sis_exams.edit');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $session = ExamSession::findOrFail($request->route('session'));
        $result = Exams::importResults($session, (string) file_get_contents($request->file('file')->getRealPath()), auth('web')->user());

        $response = back()->with('success', __('sis_exams.results_imported', ['count' => $result['imported'], 'errors' => count($result['errors'])]));
        if ($result['errors']) {
            $lines = collect(array_slice($result['errors'], 0, 5))->map(fn ($e) => __('sis_exams.line', ['n' => $e['line']]).': '.$e['error']);
            $response->with('error', $lines->implode(' '));
        }

        return $response;
    }

    public function approveResults(Request $request)
    {
        $this->must('sis_exams.approve');
        $session = ExamSession::findOrFail($request->route('session'));
        $count = Exams::approveResults($session, auth('web')->user());

        return $this->ok(__('sis_exams.results_approved', ['count' => $count]));
    }

    private function sessionData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(ExamSession::KINDS)],
            'board' => ['nullable', 'string', 'max:40'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date'],
            'academic_year_id' => ['nullable', 'integer', Rule::exists('sis_academic_years', 'id')->where('school_id', Tenant::id())],
        ]);
    }

    private function paperData(Request $request): array
    {
        return $request->validate([
            'subject_id' => ['required', 'integer', Rule::exists('sis_subjects', 'id')->where('school_id', Tenant::id())],
            'name' => ['nullable', 'string', 'max:120'],
            'paper_code' => ['nullable', 'string', 'max:20'],
            'paper_date' => ['required', 'date'],
            'starts_at' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['required', 'integer', 'between:5,600'],
            'room_ids' => ['nullable', 'array', 'max:50'],
            'room_ids.*' => ['integer'],
        ]);
    }

    private function sessionRow(ExamSession $s): array
    {
        return [
            'id' => $s->id, 'name' => $s->name, 'kind' => $s->kind, 'board' => $s->board,
            'starts_on' => $s->starts_on->toDateString(), 'ends_on' => $s->ends_on->toDateString(),
            'academic_year_id' => $s->academic_year_id, 'papers' => $s->papers_count ?? $s->papers()->count(),
            'entries' => $s->entries_count ?? $s->entries()->count(),
        ];
    }

    private function papers(ExamSession $session): array
    {
        return $session->papers()->with(['subject:id,name_en,name_ar', 'invigilators.user:id,name', 'invigilators.room:id,name'])
            ->withCount(['entries', 'entries as seated_count' => fn ($q) => $q->whereNotNull('room_id')])
            ->get()->map(fn (ExamPaper $p) => [
                'id' => $p->id, 'subject_id' => $p->subject_id, 'subject' => $p->subject?->displayName(), 'name' => $p->name,
                'paper_code' => $p->paper_code, 'date' => $p->paper_date->toDateString(), 'starts_at' => substr((string) $p->starts_at, 0, 5),
                'duration' => $p->duration_minutes, 'room_ids' => array_map('intval', $p->room_ids ?? []),
                'candidates' => $p->entries_count, 'seated' => $p->seated_count,
                'invigilators' => $p->invigilators->map(fn (ExamInvigilator $i) => [
                    'id' => $i->id, 'user' => $i->user?->name, 'room' => $i->room?->name,
                ])->values(),
            ])->values()->all();
    }

    private function candidates(ExamPaper $paper): array
    {
        return ExamEntry::with(['student:id,first_name,last_name,student_no', 'room:id,name'])->where('paper_id', $paper->id)
            ->orderBy('candidate_no')->limit(300)->get()->map(fn (ExamEntry $e) => [
                'id' => $e->id, 'name' => $e->student?->fullName(), 'student_no' => $e->student?->student_no,
                'candidate_no' => $e->candidate_no, 'accommodations' => $e->accommodations ?? [],
                'room' => $e->room?->name, 'seat' => $e->seat_no,
            ])->values()->all();
    }

    private function resultCounts(ExamSession $session): array
    {
        return ExamResult::whereIn('paper_id', $session->papers()->pluck('id'))->selectRaw('paper_id, status, count(*) as n')
            ->groupBy('paper_id', 'status')->get()->groupBy('paper_id')->map(fn ($rows) => [
                'imported' => (int) ($rows->firstWhere('status', 'imported')?->n ?? 0),
                'approved' => (int) ($rows->firstWhere('status', 'approved')?->n ?? 0),
            ])->all();
    }
}
