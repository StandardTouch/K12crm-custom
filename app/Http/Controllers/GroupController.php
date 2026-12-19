<?php

namespace App\Http\Controllers;

use App\Services\GroupDashboard;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Group dashboard: every school in the current school's education group, side by side. */
class GroupController extends Controller
{
    public function index(Request $request)
    {
        $this->must('group.view');
        $school = Tenant::school();
        $year = (int) ($request->query('year') ?: now()->addYear()->year);

        return Inertia::render('Group/Index', [
            'year' => $year,
            'rows' => GroupDashboard::forGroup($school->education_group_id, $year)->values(),
        ]);
    }
}
