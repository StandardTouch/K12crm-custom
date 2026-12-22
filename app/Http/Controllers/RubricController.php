<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\Rubric;
use App\Services\Assessments;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Rules\SchoolExists;

/** Assessment rubrics per grade: criteria with a maximum and a weight, and a pass mark. */
class RubricController extends Controller
{
    public function index()
    {
        $this->must('reviews.view');

        return Inertia::render('Admissions/Rubrics', [
            'rubrics' => Rubric::orderBy('id')->get()->map(fn (Rubric $r) => [
                'id' => $r->id, 'name' => $r->name, 'pass' => $r->pass_percent, 'grade' => $r->grade?->name,
                'criteria' => $r->criteria, 'grade_id' => $r->grade_id, 'is_active' => $r->is_active,
            ]),
            'grades' => \App\Models\Grade::orderBy('sort_order')->get(['id', 'name']),
            'canEdit' => (bool) auth('web')->user()?->can('reviews.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('reviews.edit');
        Rubric::create($this->rubricData($request) + ['is_active' => true]);

        return $this->ok(__('admissions_flow.rubric_saved'));
    }

    public function update(Request $request, Rubric $rubric)
    {
        $this->must('reviews.edit');
        $data = $this->rubricData($request);
        $shape = fn (array $criteria) => array_map(fn ($c) => [(string) $c['label'], (float) $c['max'], (float) $c['weight']], array_values($criteria));
        // Stored scores must keep their meaning once a review uses this rubric.
        if ($shape($data['criteria']) !== $shape($rubric->criteria) && Review::where('rubric_id', $rubric->id)->exists()) {
            return back()->withErrors(['criteria' => __('admissions_flow.rubric_in_use')]);
        }
        $rubric->update($data);

        return $this->ok(__('admissions_flow.rubric_saved'));
    }

    public function toggle(Rubric $rubric)
    {
        $this->must('reviews.edit');
        $rubric->update(['is_active' => ! $rubric->is_active]);

        return $this->ok(__('admissions_flow.rubric_saved'));
    }

    private function rubricData(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'pass_percent' => 'required|integer|between:1,100',
            'grade_id' => ['nullable', 'integer', new SchoolExists('grades')],
            'criteria' => 'required|array|min:1|max:12',
            'criteria.*.label' => 'required|string|max:60',
            'criteria.*.label_ar' => 'nullable|string|max:60',
            'criteria.*.max' => 'required|numeric|gt:0|max:100',
            'criteria.*.weight' => 'required|numeric|gt:0|max:10',
        ]);
        $criteria = [];
        foreach (array_values($data['criteria']) as $i => $c) {
            $criteria[] = ['key' => 'c'.($i + 1), 'label' => $c['label'], 'label_ar' => $c['label_ar'] ?? null, 'max' => (float) $c['max'], 'weight' => (float) $c['weight']];
        }

        return ['name' => $data['name'], 'grade_id' => $data['grade_id'] ?? null, 'pass_percent' => $data['pass_percent'], 'criteria' => $criteria];
    }
}
