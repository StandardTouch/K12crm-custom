<?php

namespace App\Http\Controllers;

use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Services\BankReconciliation;
use App\Services\CreditNotes;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Rules\SchoolExists;

class BankReconciliationController extends Controller
{
    public function index()
    {
        $this->must('payments.view');
        $school = Tenant::school();

        return Inertia::render('Finance/Reconciliation', [
            'currency' => $school->currency,
            'lines' => BankTransaction::with('invoice')->latest('txn_date')->latest('id')->limit(200)->get()->map(fn ($l) => [
                'id' => $l->id, 'date' => $l->txn_date->format('d M Y'), 'amount' => $school->formatMoney($l->amount_minor),
                'amount_minor' => $l->amount_minor, 'reference' => $l->reference, 'status' => $l->status,
                'invoice' => $l->invoice?->number,
            ]),
            'openInvoices' => Invoice::with('application.student')->where('status', 'Unpaid')->latest('id')->limit(300)->get()->map(fn ($i) => [
                'id' => $i->id, 'number' => $i->number, 'student' => $i->application->student->fullName(),
                'balance' => $school->formatMoney(CreditNotes::balance($i)), 'balance_minor' => CreditNotes::balance($i),
            ]),
        ]);
    }

    public function import(Request $request)
    {
        $this->must('payments.create');
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:5120']);

        $stats = BankReconciliation::import(file_get_contents($request->file('file')->getRealPath()));

        return back()->with('success', "Imported {$stats['imported']} lines, matched {$stats['matched']}, skipped {$stats['skipped']}, already here {$stats['duplicates']}.");
    }

    public function match(Request $request, BankTransaction $transaction)
    {
        $this->must('payments.create');
        $data = $request->validate(['invoice_id' => ['required', 'integer', new SchoolExists('invoices')]]);
        $invoice = Invoice::findOrFail($data['invoice_id']);

        BankReconciliation::match($transaction, $invoice, $transaction->amount_minor);

        return back()->with('success', 'Matched to '.$invoice->number.'.');
    }

    public function ignore(BankTransaction $transaction)
    {
        $this->must('payments.create');
        abort_unless($transaction->status === 'Unmatched', 422, 'Only open lines can be ignored.');
        $transaction->update(['status' => 'Ignored']);

        return back()->with('success', 'Line ignored.');
    }
}
