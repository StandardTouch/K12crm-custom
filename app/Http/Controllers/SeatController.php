<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\Grade;
use App\Models\SeatCapacity;
use App\Models\SeatReservation;
use App\Models\WaitlistEntry;
use App\Services\Seats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Rules\SchoolExists;

class SeatController extends Controller
{
    public function index(Request $request)
    {
        $this->must('seats.view');
        $year = (int) ($request->input('year') ?: now()->addYear()->year);

        $campuses = Campus::orderBy('name')->get(['id', 'name']);
        $grades = Grade::orderBy('sort_order')->get(['id', 'name']);
        $caps = SeatCapacity::where('academic_year', $year)->get()->keyBy(fn ($c) => $c->campus_id.'-'.$c->grade_id);

        $grid = $grades->map(fn ($g) => [
            'grade' => $g->name,
            'grade_id' => $g->id,
            'cells' => $campuses->map(function ($c) use ($g, $caps) {
                $cap = $caps[$c->id.'-'.$g->id] ?? null;
                if (!$cap) {
                    return ['campus_id' => $c->id, 'capacity_id' => null, 'max' => 0, 'available' => 0, 'pct' => 0, 'waitlist' => 0, 'reservations' => []];
                }
                $max = $cap->max_seats;
                $available = $cap->availableSeats();

                return [
                    'campus_id' => $c->id,
                    'capacity_id' => $cap->id,
                    'max' => $max,
                    'available' => $available,
                    'pct' => $max ? (int) round(($max - $available) / $max * 100) : 0,
                    'waitlist' => WaitlistEntry::where('seat_capacity_id', $cap->id)->where('status', 'Waiting')->count(),
                    'reservations' => SeatReservation::with('application.student')->where('seat_capacity_id', $cap->id)
                        ->where('status', 'Active')->get()->map(fn ($r) => [
                            'student' => $r->application->student->fullName(), 'ref' => $r->application->ref_no,
                            'expires' => $r->expires_at->format('d M'),
                        ]),
                ];
            })->values(),
        ]);

        return Inertia::render('Seats/Index', [
            'year' => $year,
            'campuses' => $campuses,
            'grid' => $grid,
            'canEdit' => (bool) $request->user()?->can('seats.edit'),
        ]);
    }

    public function setCapacity(Request $request)
    {
        $this->must('seats.edit');
        $data = $request->validate([
            'campus_id' => ['required', 'integer', new SchoolExists('campuses')],
            'grade_id' => ['required', 'integer', new SchoolExists('grades')],
            'academic_year' => 'required|integer',
            'max_seats' => 'required|integer|min:0|max:500',
        ]);
        $cap = SeatCapacity::updateOrCreate(
            ['campus_id' => $data['campus_id'], 'grade_id' => $data['grade_id'], 'academic_year' => $data['academic_year']],
            ['max_seats' => $data['max_seats']],
        );
        Seats::notifyWaitlistIfSeatFree($cap);

        return $this->ok(__('ui.seats.capacity_saved'));
    }

    /** Sets the same capacity on many grade and campus cells. An empty selection means all. */
    public function bulkCapacity(Request $request)
    {
        $this->must('seats.edit');
        $data = $request->validate([
            'academic_year' => 'required|integer|between:2000,2100', 'max_seats' => 'required|integer|min:0|max:500',
            'grade_ids' => 'nullable|array', 'grade_ids.*' => 'integer', 'campus_ids' => 'nullable|array', 'campus_ids.*' => 'integer',
            'only_empty' => 'boolean',
        ]);
        $grades = $this->pick(Grade::class, $data['grade_ids'] ?? []);
        $campuses = $this->pick(Campus::class, $data['campus_ids'] ?? []);

        $caps = DB::transaction(function () use ($data, $grades, $campuses, $request) {
            $saved = [];
            foreach ($grades as $grade) {
                foreach ($campuses as $campus) {
                    $key = ['campus_id' => $campus->id, 'grade_id' => $grade->id, 'academic_year' => $data['academic_year']];
                    if ($request->boolean('only_empty') && SeatCapacity::where($key)->exists()) {
                        continue;
                    }
                    $saved[] = SeatCapacity::updateOrCreate($key, ['max_seats' => $data['max_seats']]);
                }
            }

            return $saved;
        });
        // After the commit, because this sends messages.
        foreach ($caps as $cap) {
            Seats::notifyWaitlistIfSeatFree($cap);
        }

        return $this->ok(__('admissions_flow.seats_bulk_saved', ['n' => count($caps)]));
    }

    public function copyRow(Request $request)
    {
        $this->must('seats.edit');
        $data = $request->validate([
            'academic_year' => 'required|integer', 'from_grade_id' => 'required|integer',
            'to_grade_ids' => 'required|array|min:1', 'to_grade_ids.*' => 'integer',
        ]);
        $from = Grade::findOrFail($data['from_grade_id']);
        $targets = $this->pick(Grade::class, $data['to_grade_ids']);

        $caps = DB::transaction(function () use ($data, $from, $targets) {
            $saved = [];
            foreach (SeatCapacity::where('grade_id', $from->id)->where('academic_year', $data['academic_year'])->get() as $source) {
                foreach ($targets as $grade) {
                    $saved[] = SeatCapacity::updateOrCreate(
                        ['campus_id' => $source->campus_id, 'grade_id' => $grade->id, 'academic_year' => $data['academic_year']],
                        ['max_seats' => $source->max_seats],
                    );
                }
            }

            return $saved;
        });
        foreach ($caps as $cap) {
            Seats::notifyWaitlistIfSeatFree($cap);
        }

        return $this->ok(__('admissions_flow.seats_copied'));
    }

    /** The chosen records, or all of them when none is chosen. Another school's id is a 404. */
    private function pick(string $model, array $ids)
    {
        if (! $ids) {
            return $model::all();
        }
        $found = $model::whereIn('id', $ids)->get();
        abort_if($found->count() !== count(array_unique($ids)), 404);

        return $found;
    }

    /** Releases expired reservations now (the scheduler runs this daily too). */
    public function release()
    {
        $this->must('seats.edit');
        $n = Seats::releaseExpired();

        return $this->ok(__('ui.seats.released_expired_reservation_s', ['count' => $n]));
    }
}
