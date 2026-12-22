<?php

namespace App\Http\Controllers;

use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Services\BankReconciliation;
use App\Services\InvoiceHistory;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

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
            'openInvoices' => Invoice::open()->withLedgerSums()->with('application.student')->latest('id')->limit(300)->get()->map(fn ($i) => [
                'id' => $i->id, 'number' => $i->number, 'student' => $i->application->student->fullName(),
                'balance' => $school->formatMoney($i->loadedBalance()), 'balance_minor' => $i->loadedBalance(),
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
        $currency = Tenant::school()->currency;
        // No exists: rule, which is not school scoped. The scoped lookup gives 404 instead.
        $data = $request->validate([
            'invoice_id' => 'required_without:allocations|integer',
            'allocations' => 'required_without:invoice_id|array|min:1',
            'allocations.*.invoice_id' => 'required|integer',
            'allocations.*.amount' => ['required', 'numeric', 'min:0.001', Money::rule($currency)],
        ]);

        if (empty($data['allocations'])) {
            BankReconciliation::match($transaction, Invoice::findOrFail($data['invoice_id']), $transaction->amount_minor);
        } else {
            BankReconciliation::allocate($transaction, array_values(array_map(fn ($a) => [
                'invoice_id' => (int) $a['invoice_id'], 'amount_minor' => Money::toMinor($a['amount'], $currency),
            ], $data['allocations'])));
        }

        return back()->with('success', __('finance.bank_matched'));
    }

    public function ignore(Request $request, BankTransaction $transaction)
    {
        $this->must('payments.create');
        $data = $request->validate(['reason' => 'nullable|string|max:255']);
        abort_unless($transaction->status === 'Unmatched', 422, __('finance.line_not_open'));
        $transaction->update(['status' => 'Ignored']);
        InvoiceHistory::record($transaction, 'status', 'Unmatched', 'Ignored', $data['reason'] ?? null);

        return back()->with('success', 'Line ignored.');
    }
}
