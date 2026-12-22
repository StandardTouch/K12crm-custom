<?php

namespace App\Http\Controllers;

use App\Models\Alumnus;
use App\Models\ReenrolmentRecord;
use App\Services\Activities;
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
                'contact_email' => $a->contact_email, 'contact_phone' => $a->contact_phone,
                'consent_at' => $a->consent_at?->format('d M Y'), 'consent_source' => $a->consent_source,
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
            'contact_consent' => 'boolean', 'current_school_or_work' => 'nullable|string|max:200', 'contact_phone' => 'nullable|string|max:30',
        ]);
        if (! empty($data['contact_consent'])) {
            $data += ['consent_at' => now(), 'consent_by' => auth('web')->id(), 'consent_source' => 'form'];
        }
        Alumnus::create($data);

        return $this->ok(__('alumni.added'));
    }

    /** Details only. Consent is changed through consent() so it is always recorded. */
    public function update(Request $request, Alumnus $alumnus)
    {
        $this->must('alumni.edit');
        $alumnus->update($request->validate([
            'name' => 'required|string|max:160', 'last_grade' => 'nullable|string|max:60',
            'leaving_year' => 'nullable|integer|between:1990,2100', 'contact_email' => 'nullable|email',
            'contact_phone' => 'nullable|string|max:30', 'current_school_or_work' => 'nullable|string|max:200',
        ]));

        return $this->ok(__('alumni.updated'));
    }

    public function consent(Request $request, Alumnus $alumnus)
    {
        $this->must('alumni.edit');
        $data = $request->validate(['consent' => 'required|boolean', 'source' => 'required_if:consent,true,1|nullable|in:phone,email,in_person,form']);
        $to = (bool) $data['consent'];
        $source = $to ? $data['source'] : null;
        $from = $alumnus->contact_consent;
        $alumnus->update(['contact_consent' => $to, 'consent_at' => now(), 'consent_by' => auth('web')->id(), 'consent_source' => $source]);
        Activities::log($alumnus, 'system', 'Contact consent: '.($from ? 'yes' : 'no').' → '.($to ? 'yes' : 'no').($source ? ' ('.$source.')' : ''), auth('web')->id());

        return $this->ok(__($to ? 'alumni.consent_recorded' : 'alumni.consent_withdrawn'));
    }

    public function destroy(Alumnus $alumnus)
    {
        $this->must('alumni.edit');
        $alumnus->delete();

        return $this->ok(__('alumni.deleted'));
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

        return $this->ok(__('alumni.added_from_leaver'));
    }
}
