<?php

namespace App\Http\Controllers;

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
                'id' => $r->id, 'name' => $r->name, 'pass' => $r->pass_percent, 'grade' => $r->grade?->name ?? 'All grades',
                'criteria' => collect($r->criteria)->map(fn ($c) => $c['label'].' (max '.$c['max'].', weight '.$c['weight'].')')->implode(' · '),
            ]),
            'grades' => \App\Models\Grade::orderBy('sort_order')->get(['id', 'name']),
            'canEdit' => (bool) auth('web')->user()?->can('reviews.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('reviews.edit');
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'pass_percent' => 'required|integer|between:1,100',
            'criteria' => 'required|string|max:1000', // "Academic:10:2, Social:5:1"
            'grade_id' => ['nullable', 'integer', new SchoolExists('grades')],
        ]);
        $criteria = [];
        foreach (array_filter(array_map('trim', explode(',', $data['criteria']))) as $i => $part) {
            $bits = array_map('trim', explode(':', $part));
            abort_unless(count($bits) === 3 && is_numeric($bits[1]) && is_numeric($bits[2]) && (float) $bits[1] > 0 && (float) $bits[2] > 0, 422, 'Use Name:max:weight, separated by commas.');
            $criteria[] = ['key' => 'c'.($i + 1), 'label' => $bits[0], 'max' => (float) $bits[1], 'weight' => (float) $bits[2]];
        }
        abort_unless($criteria, 422, 'Add at least one criterion.');
        Rubric::create(['name' => $data['name'], 'grade_id' => $data['grade_id'] ?? null, 'pass_percent' => $data['pass_percent'], 'criteria' => $criteria, 'is_active' => true]);

        return $this->ok('Rubric saved.');
    }
}
