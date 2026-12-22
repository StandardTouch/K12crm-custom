<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Support\InUse;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Campuses, edited in place in the setup wizard. Binding goes through the school scope. */
class CampusController extends Controller
{
    public function store(Request $request)
    {
        $this->must('settings.edit');
        Campus::create($this->validated($request) + ['is_demo' => false]);

        return $this->ok(__('settings.campus_saved'));
    }

    public function update(Request $request, Campus $campus)
    {
        $this->must('settings.edit');
        $campus->update($this->validated($request, $campus));

        return $this->ok(__('settings.campus_saved'));
    }

    public function destroy(Campus $campus)
    {
        $this->must('settings.edit');
        if (Campus::count() === 1) {
            return back()->with('error', __('settings.campus_last'));
        }
        if (InUse::campus($campus->id)) {
            return back()->with('error', __('settings.campus_in_use'));
        }
        $campus->delete();

        return $this->ok(__('settings.campus_deleted'));
    }

    private function validated(Request $request, ?Campus $campus = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('campuses', 'name')->where('school_id', Tenant::id())->ignore($campus?->id)],
            'address' => 'nullable|string|max:255',
        ]);
    }
}
