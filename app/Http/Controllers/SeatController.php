<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\Grade;
use App\Models\SeatCapacity;
use App\Models\SeatReservation;
use App\Models\WaitlistEntry;
use App\Services\Seats;
use Illuminate\Http\Request;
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

        return $this->ok('Capacity saved.');
    }

    /** Releases expired reservations now (the scheduler runs this daily too). */
    public function release()
    {
        $this->must('seats.edit');
        $n = Seats::releaseExpired();

        return $this->ok("Released {$n} expired reservation(s).");
    }
}
