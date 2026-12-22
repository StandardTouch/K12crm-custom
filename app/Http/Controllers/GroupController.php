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
        $default = now()->addYear()->year;
        $year = (int) $request->query('year', $default);
        if ($year < now()->year - 3 || $year > now()->year + 2) {
            $year = $default;
        }
        $memberIds = $request->user()->schools()->pluck('schools.id')->all();
        $rows = GroupDashboard::forGroup($school->education_group_id, $year)
            ->map(fn (array $r) => $r + ['member' => in_array($r['school_id'], $memberIds)])->values();

        return Inertia::render('Group/Index', [
            'year' => $year,
            'years' => range(now()->year - 2, now()->year + 1),
            'group' => $school->educationGroup?->name,
            'rows' => $rows,
            'totals' => GroupDashboard::totals($rows),
        ]);
    }
}
