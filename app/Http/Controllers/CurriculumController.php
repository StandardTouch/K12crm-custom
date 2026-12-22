<?php

namespace App\Http\Controllers;

use App\Models\Curriculum;
use App\Models\Grade;
use App\Services\Curricula;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Settings > Curricula: each curriculum's age cut-off, and which curriculum each grade follows. */
class CurriculumController extends Controller
{
    public function index()
    {
        $this->must('settings.view');
        Curricula::seedPresets();

        return Inertia::render('Settings/Curricula', [
            'curricula' => Curriculum::orderBy('id')->get(['id', 'key', 'name_en', 'name_ar', 'cutoff_month', 'cutoff_day', 'is_active']),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name', 'curriculum_id']),
            'canEdit' => (bool) auth()->user()?->can('settings.edit'),
        ]);
    }

    public function save(Request $request)
    {
        $this->must('settings.edit');

        $data = $request->validate([
            'curricula' => 'required|array|max:50',
            'curricula.*.id' => 'required|integer',
            'curricula.*.name_en' => 'required|string|max:120',
            'curricula.*.name_ar' => 'nullable|string|max:120',
            'curricula.*.cutoff_month' => 'required|integer|between:1,12',
            'curricula.*.cutoff_day' => 'required|integer|between:1,31',
            'curricula.*.is_active' => 'boolean',
            'grades' => 'nullable|array|max:200',
            'grades.*.id' => 'required|integer',
            'grades.*.curriculum_id' => 'nullable|integer',
        ]);

        foreach ($data['curricula'] as $row) {
            // A day that does not exist (31 April, 30 February) is refused. 2024 is a leap year, so 29 February is allowed.
            abort_unless(checkdate((int) $row['cutoff_month'], (int) $row['cutoff_day'], 2024), 422, __('settings.date_invalid'));
        }

        DB::transaction(function () use ($data) {
            foreach ($data['curricula'] as $row) {
                // Looked up through the school scope, so another school's row gives a 404 and nothing is saved.
                Curriculum::findOrFail($row['id'])->update([
                    'name_en' => $row['name_en'],
                    'name_ar' => $row['name_ar'] ?? null,
                    'cutoff_month' => $row['cutoff_month'],
                    'cutoff_day' => $row['cutoff_day'],
                    'is_active' => (bool) ($row['is_active'] ?? true),
                ]);
            }

            foreach ($data['grades'] ?? [] as $row) {
                $curriculumId = $row['curriculum_id'] ? Curriculum::findOrFail($row['curriculum_id'])->id : null;
                Grade::findOrFail($row['id'])->update(['curriculum_id' => $curriculumId]);
            }
        });

        return $this->ok(__('settings.curricula_saved'));
    }
}
