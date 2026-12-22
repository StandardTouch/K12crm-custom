<?php

namespace App\Http\Controllers;

use App\Models\Grade;
use App\Support\InUse;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Grades, edited in place in the setup wizard. Binding goes through the school scope. */
class GradeController extends Controller
{
    public function store(Request $request)
    {
        $this->must('settings.edit');
        $data = $this->validated($request);
        $data['sort_order'] ??= (int) Grade::max('sort_order') + 1;
        Grade::create($data);

        return $this->ok(__('settings.grade_saved'));
    }

    public function update(Request $request, Grade $grade)
    {
        $this->must('settings.edit');
        $data = $this->validated($request, $grade);
        $data['sort_order'] ??= $grade->sort_order;
        $grade->update($data);

        return $this->ok(__('settings.grade_saved'));
    }

    public function destroy(Grade $grade)
    {
        $this->must('settings.edit');
        if (Grade::count() === 1) {
            return back()->with('error', __('settings.grade_last'));
        }
        if (InUse::grade($grade->id)) {
            return back()->with('error', __('settings.grade_in_use'));
        }
        $grade->delete();

        return $this->ok(__('settings.grade_deleted'));
    }

    private function validated(Request $request, ?Grade $grade = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('grades', 'name')->where('school_id', Tenant::id())->ignore($grade?->id)],
            'min_age' => 'required|integer|min:2|max:25',
            'max_age' => 'required|integer|gte:min_age|max:25',
            'sort_order' => 'nullable|integer|min:1|max:99',
        ]);
    }
}
