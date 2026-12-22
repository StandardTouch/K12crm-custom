<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\Achievement;
use App\Models\Sis\DigitalId;
use App\Models\Sis\House;
use App\Models\Sis\JournalEntry;
use App\Models\Sis\PortfolioItem;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Achievements;
use App\Services\Sis\DigitalIds;
use App\Services\Sis\Houses;
use App\Services\Sis\Journal;
use App\Services\Sis\Portfolio;
use App\Services\Sis\SisPolicy;
use App\Support\Tenant;
use Bacon\BaconQrCode\Renderer\Image\SvgImageBackEnd;
use Bacon\BaconQrCode\Renderer\ImageRenderer;
use Bacon\BaconQrCode\Renderer\RendererStyle\RendererStyle;
use Bacon\BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Engagement page (SIS-33 to SIS-38): journal, portfolio, houses, achievements and digital IDs. One page, tabs in ?tab=. */
class EngagementController extends Controller
{
    public const TABS = ['journal', 'portfolio', 'houses', 'achievements', 'ids'];

    public function index(Request $request)
    {
        $this->must('sis_students.view');
        $user = $request->user('web');
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'journal';
        $q = trim((string) $request->query('q', ''));

        $students = SisPolicy::scopeStudents(Student::query(), $user)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")->orWhere('student_no', 'like', "%{$q}%")))
            ->orderBy('first_name')->limit(30)->get(['id', 'first_name', 'last_name', 'student_no'])
            ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->fullName(), 'studentNo' => $s->student_no]);

        $student = null;
        if ($request->query('student')) {
            $model = Student::findOrFail($request->query('student'));
            abort_unless(SisPolicy::canSeeStudent($user, $model), 404);
            $student = $this->studentDetail($user, $model);
        }

        $leaderboard = Houses::leaderboard();

        return Inertia::render('Sis/Engagement/Index', [
            'tab' => $tab,
            'q' => $q,
            'students' => $students,
            'student' => $student,
            'can' => [
                'journalWrite' => (bool) $user->can('sis_reports.edit'),
                'journalApprove' => (bool) $user->can('sis_reports.approve'),
                'portfolioApprove' => (bool) ($user->can('sis_grades.enter') || $user->can('sis_students.edit')),
                'edit' => (bool) $user->can('sis_students.edit'),
                'points' => (bool) $user->can('sis_behaviour.edit'),
                'achievements' => (bool) ($user->can('sis_students.edit') || $user->can('sis_reports.edit')),
            ],
            'leaderboard' => $leaderboard,
            'houses' => Houses::all()->map(fn (House $h) => ['id' => $h->id, 'name' => $h->name, 'color' => $h->color])->values(),
            'competitions' => \App\Models\Sis\HouseCompetition::orderByDesc('starts_on')->limit(20)->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'startsOn' => $c->starts_on->toDateString(), 'endsOn' => $c->ends_on->toDateString()])->values(),
            'staff' => $tab === 'ids' ? User::whereIn('id', Tenant::school()->users()->select('users.id'))
                ->when($request->query('staff_q'), fn ($b, $term) => $b->where('name', 'like', "%{$term}%"))
                ->orderBy('name')->paginate(50, ['id', 'name'], 'staff_page')->withQueryString()
                ->through(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'card' => $this->cardState('staff', $u->id)]) : null,
            'staffQ' => (string) $request->query('staff_q', ''),
            'achievementKinds' => Achievements::KINDS,
        ]);
    }

    /** @return array<string, mixed> */
    private function studentDetail(User $viewer, Student $student): array
    {
        $house = Houses::houseFor($student);
        $journal = Journal::forStaff($student)->map(fn (JournalEntry $e) => [
            'id' => $e->id, 'observedOn' => $e->observed_on->toDateString(), 'milestone' => $e->milestone, 'observation' => $e->observation,
            'status' => $e->status, 'photoUrl' => Journal::photoUrl($e, 'sis.engagement.journal.photo'),
            'canApprove' => $e->status === 'draft' && (int) $e->author_id !== (int) $viewer->id,
        ])->values();
        $portfolio = Portfolio::forStudent($student)->map(fn (PortfolioItem $p) => [
            'id' => $p->id, 'title' => $p->title, 'reflection' => $p->reflection, 'status' => $p->status,
        ])->values();
        $achievements = Achievements::forStudent($student)->map(fn (Achievement $a) => [
            'id' => $a->id, 'kind' => $a->kind, 'title' => $a->title, 'organisation' => $a->organisation,
            'occurredOn' => $a->occurred_on?->toDateString(), 'hours' => $a->hours,
        ])->values();

        return [
            'id' => $student->id,
            'name' => $student->fullName(),
            'house' => $house ? ['id' => $house->id, 'name' => $house->name] : null,
            'journal' => $journal,
            'portfolio' => $portfolio,
            'achievements' => $achievements,
            'volunteerHours' => Achievements::volunteerHours($student),
            'card' => $this->cardState('student', $student->id),
        ];
    }

    /** @return array{active: ?array, history: list<array>} */
    private function cardState(string $type, int $id): array
    {
        $active = DigitalIds::activeFor($type, $id);
        $history = DigitalId::where('holder_type', $type)->where('holder_id', $id)->orderByDesc('version')->limit(10)->get()
            ->map(fn (DigitalId $d) => ['id' => $d->id, 'version' => $d->version, 'status' => $d->status, 'issuedAt' => $d->issued_at->toDateTimeString()])->values()->all();

        return [
            'active' => $active ? ['id' => $active->id, 'version' => $active->version, 'issuedAt' => $active->issued_at->toDateTimeString()] : null,
            'history' => $history,
        ];
    }

    public function storeJournal(Request $request)
    {
        $this->must('sis_reports.edit');
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', Tenant::id())],
            'observed_on' => ['required', 'date'],
            'milestone' => ['nullable', 'string', 'max:120'],
            'observation' => ['required', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        $student = Student::findOrFail($data['student_id']);
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), $student), 404);
        Journal::add($student, $data, $request->user('web'), $request->file('photo'));

        return redirect()->route('sis.engagement.index', ['tab' => 'journal', 'student' => $student->id])->with('success', __('sis_engagement.flash_entry_saved'));
    }

    public function approveJournal(Request $request, JournalEntry $entry)
    {
        $this->must('sis_reports.approve');
        $user = $request->user('web');
        abort_unless(SisPolicy::canSeeStudent($user, $entry->student), 404);
        // A second person approves: nobody approves their own observation.
        abort_if((int) $entry->author_id === (int) $user->id, 422, __('sis_engagement.error_own_entry'));
        Journal::approve($entry, $user);

        return back()->with('success', __('sis_engagement.flash_entry_approved'));
    }

    public function journalPhoto(Request $request, JournalEntry $entry)
    {
        $this->must('sis_students.view');
        $user = $request->user('web');
        abort_unless(SisPolicy::canSeeStudent($user, $entry->student), 404);
        abort_unless($entry->photo_path, 404);
        abort_unless(Journal::photoLinkValid($entry, $request->query('e'), $request->query('s')), 403);

        return Storage::disk('local')->response($entry->photo_path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    public function approvePortfolio(Request $request, PortfolioItem $item)
    {
        $this->mustAny(['sis_grades.enter', 'sis_students.edit']);
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), $item->student), 404);
        Portfolio::approve($item, $request->user('web'));

        return back()->with('success', __('sis_engagement.flash_portfolio_approved'));
    }

    public function storeHouse(Request $request)
    {
        $this->must('sis_students.edit');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('sis_houses', 'name')->where('school_id', Tenant::id())],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        Houses::addHouse($data, $request->user('web'));

        return back()->with('success', __('sis_engagement.flash_house_saved'));
    }

    public function assignHouse(Request $request)
    {
        $this->must('sis_students.edit');
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', Tenant::id())],
            'house_id' => ['required', Rule::exists('sis_houses', 'id')->where('school_id', Tenant::id())],
        ]);
        $student = Student::findOrFail($data['student_id']);
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), $student), 404);
        Houses::assign($student, House::findOrFail($data['house_id']), $request->user('web'));

        return back()->with('success', __('sis_engagement.flash_house_assigned'));
    }

    public function awardPoints(Request $request, House $house)
    {
        $this->must('sis_behaviour.edit');
        $data = $request->validate([
            'points' => ['required', 'integer', 'between:-'.Houses::MAX_POINTS.','.Houses::MAX_POINTS, 'not_in:0'],
            'reason' => ['required', 'string', 'max:200'],
            'student_id' => ['nullable', Rule::exists('students', 'id')->where('school_id', Tenant::id())],
        ]);
        $student = null;
        if (! empty($data['student_id'])) {
            $student = Student::findOrFail($data['student_id']);
            abort_unless(SisPolicy::canSeeStudent($request->user('web'), $student), 404);
        }
        try {
            Houses::award($house, $student, (int) $data['points'], $data['reason'], $request->user('web'));
        } catch (\App\Services\Sis\SisRuleException $e) {
            return back()->withErrors(['points' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_engagement.flash_points_saved'));
    }

    public function storeCompetition(Request $request)
    {
        $this->must('sis_students.edit');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ]);
        Houses::addCompetition($data, $request->user('web'));

        return back()->with('success', __('sis_engagement.flash_competition_saved'));
    }

    public function storeAchievement(Request $request)
    {
        $this->mustAny(['sis_students.edit', 'sis_reports.edit']);
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', Tenant::id())],
            'kind' => ['required', Rule::in(Achievements::KINDS)],
            'title' => ['required', 'string', 'max:160'],
            'organisation' => ['nullable', 'string', 'max:160'],
            'occurred_on' => ['nullable', 'date'],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $student = Student::findOrFail($data['student_id']);
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), $student), 404);
        Achievements::add($student, $data, $request->user('web'));

        return redirect()->route('sis.engagement.index', ['tab' => 'achievements', 'student' => $student->id])->with('success', __('sis_engagement.flash_achievement_saved'));
    }

    public function issueId(Request $request)
    {
        $this->must('sis_students.edit');
        $data = $request->validate([
            'holder_type' => ['required', Rule::in(DigitalIds::HOLDER_TYPES)],
            'holder_id' => ['required', 'integer'],
        ]);
        if ($data['holder_type'] === 'student') {
            $student = Student::where('id', $data['holder_id'])->firstOrFail();
            abort_unless(SisPolicy::canSeeStudent($request->user('web'), $student), 404);
        } else {
            abort_unless(Tenant::school()->users()->where('users.id', $data['holder_id'])->exists(), 404);
        }
        DigitalIds::issue($data['holder_type'], (int) $data['holder_id'], $request->user('web'));

        return back()->with('success', __('sis_engagement.flash_card_issued'));
    }

    public function revokeId(Request $request, DigitalId $digitalId)
    {
        $this->must('sis_students.edit');
        if ($digitalId->holder_type === 'student') {
            abort_unless(SisPolicy::canSeeStudent($request->user('web'), Student::findOrFail($digitalId->holder_id)), 404);
        }
        DigitalIds::revoke($digitalId, $request->user('web'));

        return back()->with('success', __('sis_engagement.flash_card_revoked'));
    }

    /** Printable card: photo (students), name, school, version and a QR code to the verification page. */
    public function card(Request $request, DigitalId $digitalId)
    {
        $this->must('sis_students.view');
        $user = $request->user('web');
        $student = null;
        if ($digitalId->holder_type === 'student') {
            $student = Student::findOrFail($digitalId->holder_id);
            abort_unless(SisPolicy::canSeeStudent($user, $student), 404);
        } else {
            abort_unless((int) $digitalId->holder_id === (int) $user->id || $user->can('sis_students.edit'), 403);
        }

        return view('sis.id-card', [
            'name' => DigitalIds::holderName($digitalId),
            'role' => $student ? __('sis_engagement.card_student') : __('sis_engagement.card_staff'),
            'school' => Tenant::school()?->name,
            'version' => $digitalId->version,
            'status' => $digitalId->status,
            'photoUrl' => $student ? \App\Services\Sis\StudentProfile::photoUrl($student) : null,
            'qr' => self::qr(DigitalIds::verifyUrl($digitalId)),
            'verifyUrl' => DigitalIds::verifyUrl($digitalId),
        ]);
    }

    /** SVG QR code. Empty when the QR library is not installed, and the card then shows the link as text. */
    public static function qr(string $text): ?string
    {
        if (! class_exists(Writer::class)) {
            return null;
        }
        $renderer = new ImageRenderer(new RendererStyle(180), new SvgImageBackEnd());

        return (new Writer($renderer))->writeString($text);
    }
}
