<?php

namespace App\Http\Controllers;

use App\Models\Alumnus;
use App\Models\ReenrolmentRecord;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Alumni records. Leavers from re-enrolment can be added in one click. Only consented alumni are contacted. */
class AlumniController extends Controller
{
    public function index(Request $request)
    {
        $this->must('alumni.view');
        $q = trim((string) $request->query('q', ''));

        $query = Alumnus::orderByDesc('leaving_year')->orderBy('name');
        if ($q !== '') {
            $query->where('name', 'like', '%'.$q.'%');
        }

        return Inertia::render('Alumni/Index', [
            'q' => $q,
            'alumni' => $query->limit(300)->get()->map(fn (Alumnus $a) => [
                'id' => $a->id, 'name' => $a->name, 'last_grade' => $a->last_grade, 'leaving_year' => $a->leaving_year,
                'consent' => $a->contact_consent, 'now' => $a->current_school_or_work,
            ]),
            'canEdit' => (bool) auth('web')->user()?->can('alumni.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('alumni.edit');
        $data = $request->validate([
            'name' => 'required|string|max:160', 'last_grade' => 'nullable|string|max:60',
            'leaving_year' => 'nullable|integer|between:1990,2100', 'contact_email' => 'nullable|email',
            'contact_consent' => 'boolean', 'current_school_or_work' => 'nullable|string|max:200',
        ]);
        Alumnus::create($data);

        return $this->ok('Alumnus added.');
    }

    /** Adds a family that is leaving to the alumni list, with no contact consent until they give it. */
    public function fromLeaver(ReenrolmentRecord $record)
    {
        $this->must('alumni.edit');
        $record->loadMissing(['student', 'family', 'cycle']);
        Alumnus::firstOrCreate(
            ['name' => $record->student->first_name.' '.$record->student->last_name, 'leaving_year' => $record->cycle->academic_year - 1],
            ['family_id' => $record->family_id, 'contact_email' => $record->family->primary_email, 'contact_consent' => false, 'notes' => $record->reason],
        );

        return $this->ok('Added to alumni.');
    }
}
