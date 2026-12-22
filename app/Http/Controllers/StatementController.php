<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Services\Pdf;
use App\Services\Statements;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;

class StatementController extends Controller
{
    public function show(Request $request, Family $family)
    {
        $this->must('invoices.view');

        return $this->render($request, $family);
    }

    public function parent(Request $request)
    {
        return $this->render($request, $request->user()->family, $request->user()->visibleStudentIds());
    }

    private function render(Request $request, Family $family, ?array $studentIds = null)
    {
        $data = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $from = isset($data['from']) ? Carbon::parse($data['from']) : null;
        $to = isset($data['to']) ? Carbon::parse($data['to']) : null;

        $statement = Statements::forFamily($family, $from, $to, $studentIds);
        $school = Tenant::school();

        $period = ($from ? $from->format('d M Y') : __('statements.all_time')).' – '.($to ? $to->format('d M Y') : now()->format('d M Y'));

        return Pdf::render('pdf.statement', $statement + [
            'money' => fn (int $minor) => $school->formatMoney($minor),
            'period' => $period,
        ], 'statement-'.$family->id.'.pdf');
    }
}
