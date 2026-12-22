<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\CreditNotes;
use App\Support\Tenant;
use Inertia\Inertia;

/** Role home pages of the staff app. */
class HomeController extends Controller
{
    /** Due today, overdue and collected today, using the school's own day. */
    public function finance()
    {
        $this->must('invoices.view');
        $school = Tenant::school();
        $tz = $school->timezone ?: config('app.timezone');
        $today = now($tz)->toDateString();
        $start = now($tz)->startOfDay()->utc();
        $end = now($tz)->endOfDay()->utc();

        $open = Invoice::with('application.student')->where('status', 'Unpaid')->whereNotNull('due_on');
        $dueToday = (clone $open)->whereDate('due_on', $today)->get();
        $overdue = (clone $open)->whereDate('due_on', '<', $today)->orderBy('due_on')->get();
        $balances = $dueToday->concat($overdue)->mapWithKeys(fn (Invoice $i) => [$i->id => CreditNotes::balance($i)]);
        $total = fn ($invoices) => $school->formatMoney((int) $invoices->sum(fn ($i) => $balances[$i->id]));

        return Inertia::render('Home/Finance', [
            'today' => $today,
            'due_today' => ['count' => $dueToday->count(), 'total' => $total($dueToday)],
            'overdue' => ['count' => $overdue->count(), 'total' => $total($overdue)],
            'collected_today' => $school->formatMoney((int) Payment::where('status', 'Succeeded')->whereBetween('created_at', [$start, $end])->sum('amount_minor')),
            'oldest_overdue' => $overdue->take(10)->map(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->number,
                'student' => $i->application?->student?->fullName(),
                'due_on' => $i->due_on->format('Y-m-d'),
                'balance' => $school->formatMoney($balances[$i->id]),
                'app_id' => $i->application_id,
            ])->values(),
        ]);
    }
}
