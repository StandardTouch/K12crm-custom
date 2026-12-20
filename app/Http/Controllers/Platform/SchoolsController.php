<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Services\Sis\Sis;
use App\Services\Sis\SisDemo;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** StandardTouch platform admin: every school, with the SIS switch. Super admin only (EnsureSuperAdmin). */
class SchoolsController extends Controller
{
    public function index()
    {
        $schools = School::with(['educationGroup:id,name', 'enabledBy:id,name'])->orderBy('name')->get()->map(fn (School $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'country' => $s->country,
            'group' => $s->educationGroup?->name,
            'is_demo' => (bool) $s->is_demo,
            'sis_enabled' => (bool) $s->sis_enabled,
            'sis_enabled_at' => $s->sis_enabled_at?->format('Y-m-d H:i'),
            'sis_enabled_by' => $s->enabledBy?->name,
        ]);

        return Inertia::render('Platform/Schools', ['schools' => $schools]);
    }

    public function toggle(Request $request, int $schoolId)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        $school = School::findOrFail($schoolId);
        $actor = $request->user('web');

        $data['enabled'] ? Sis::enable($school, $actor) : Sis::disable($school, $actor);

        return back()->with('success', __($data['enabled'] ? 'sis_platform.sis_on' : 'sis_platform.sis_off', ['school' => $school->name]));
    }

    public function loadDemo(int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        if (! Sis::enabled($school)) {
            return back()->with('error', __('sis_platform.turn_on_first'));
        }
        SisDemo::load($school);

        return back()->with('success', __('sis_platform.demo_loaded', ['school' => $school->name]));
    }
}
