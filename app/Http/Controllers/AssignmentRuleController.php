<?php

namespace App\Http\Controllers;

use App\Models\AssignmentRule;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Settings > Lead distribution: rules that send new leads to officers, and who is away. */
class AssignmentRuleController extends Controller
{
    public function index()
    {
        $this->must('settings.view');
        $schoolId = Tenant::id();

        $officers = User::query()
            ->whereHas('schools', fn ($q) => $q->where('schools.id', $schoolId))
            ->role(['Admissions officer', 'Admissions manager'])
            ->orderBy('name')->get(['users.id', 'users.name']);
        $away = DB::table('school_user')->where('school_id', $schoolId)->where('away_from_assignment', true)->pluck('user_id');

        return Inertia::render('Settings/Distribution', [
            'rules' => AssignmentRule::orderBy('priority')->orderBy('id')->get()->map(fn ($r) => [
                'id' => $r->id, 'name' => $r->name, 'priority' => $r->priority, 'is_active' => $r->is_active,
                'campus_id' => $r->campus_id, 'grade_id' => $r->grade_id, 'language' => $r->language, 'source' => $r->source,
                'officer_ids' => $r->officer_ids,
            ]),
            'officers' => $officers->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'away' => $away->contains($u->id)])->values(),
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'sources' => ['website', 'whatsapp', 'google', 'meta', 'referral', 'walk-in', 'open day', 'call'],
            'canEdit' => (bool) auth()->user()?->can('settings.edit'),
        ]);
    }

    public function save(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate([
            'rules' => 'present|array|max:100',
            'rules.*.id' => 'nullable|integer',
            'rules.*.name' => 'required|string|max:120',
            'rules.*.priority' => 'required|integer|min:1|max:9999',
            'rules.*.is_active' => 'boolean',
            'rules.*.campus_id' => 'nullable|integer',
            'rules.*.grade_id' => 'nullable|integer',
            'rules.*.language' => 'nullable|in:en,ar',
            'rules.*.source' => 'nullable|string|max:40',
            'rules.*.officer_ids' => 'required|array|min:1|max:50',
            'rules.*.officer_ids.*' => 'integer',
            'away' => 'present|array|max:200',
            'away.*' => 'integer',
        ]);

        $schoolId = Tenant::id();
        $officerIds = User::query()->whereHas('schools', fn ($q) => $q->where('schools.id', $schoolId))
            ->role(['Admissions officer', 'Admissions manager'])->pluck('id');

        // Everything named must belong to this school. Anything else is refused before a row changes.
        foreach ($data['rules'] as $row) {
            abort_unless(collect($row['officer_ids'])->every(fn ($id) => $officerIds->contains($id)), 422, 'Choose officers from this school.');
            if (! empty($row['campus_id'])) {
                Campus::findOrFail($row['campus_id']);
            }
            if (! empty($row['grade_id'])) {
                Grade::findOrFail($row['grade_id']);
            }
        }
        abort_unless(collect($data['away'])->every(fn ($id) => $officerIds->contains($id)), 422, 'Choose officers from this school.');

        DB::transaction(function () use ($data, $schoolId, $officerIds) {
            $keep = [];
            foreach (array_values($data['rules']) as $i => $row) {
                $attrs = [
                    'name' => $row['name'], 'priority' => $row['priority'], 'is_active' => (bool) ($row['is_active'] ?? true),
                    'campus_id' => $row['campus_id'] ?: null, 'grade_id' => $row['grade_id'] ?: null,
                    'language' => $row['language'] ?: null, 'source' => $row['source'] ?: null,
                    'officer_ids' => array_values(array_unique(array_map('intval', $row['officer_ids']))),
                ];
                $rule = ! empty($row['id']) ? AssignmentRule::findOrFail($row['id']) : new AssignmentRule(['school_id' => $schoolId]);
                $rule->fill($attrs)->save();
                $keep[] = $rule->id;
            }
            AssignmentRule::whereNotIn('id', $keep)->delete();

            DB::table('school_user')->where('school_id', $schoolId)->update(['away_from_assignment' => false]);
            if ($data['away']) {
                DB::table('school_user')->where('school_id', $schoolId)->whereIn('user_id', $data['away'])->update(['away_from_assignment' => true]);
            }
        });

        return $this->ok('Lead distribution saved.');
    }
}
