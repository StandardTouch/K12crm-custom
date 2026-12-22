<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\FeeItem;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\CreditNotes;
use App\Services\Finance;
use App\Services\Pipeline;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FinanceController extends Controller
{
    public function index()
    {
        $this->must('invoices.view');
        $school = Tenant::school();

        return Inertia::render('Finance/Index', [
            'fees' => FeeItem::orderBy('id')->get()->map(fn ($f) => [
                'id' => $f->id, 'name' => $f->name, 'amount' => $school->formatMoney($f->amount_minor), 'amount_minor' => $f->amount_minor,
            ]),
            'vat' => $school->vat_basis_points / 100,
            'currency' => $school->currency,
            'invoices' => Invoice::with('application.student')->latest()->get()->map(fn ($i) => [
                'id' => $i->id, 'number' => $i->number, 'student' => $i->application->student->fullName(),
                'ref' => $i->application->ref_no, 'total' => $school->formatMoney($i->total_minor), 'status' => $i->status,
                'vat' => $school->formatMoney($i->vat_minor), 'app_id' => $i->application_id, 'family_id' => $i->application->family_id,
                'balance' => $school->formatMoney(CreditNotes::balance($i)),
                'due_on' => $i->due_on?->toDateString(),
                'credit_notes' => $i->creditNotes()->get()->map(fn ($c) => ['id' => $c->id, 'number' => $c->number, 'total' => $school->formatMoney($c->total_minor)])->values(),
            ]),
            'payments' => Payment::with('invoice')->latest()->limit(50)->get()->map(fn ($p) => [
                'id' => $p->id, 'invoice' => $p->invoice->number, 'amount' => $school->formatMoney($p->amount_minor),
                'method' => $p->method, 'status' => $p->status, 'reference' => $p->reference, 'receipt' => $p->status === 'Succeeded',
            ]),
            'totals' => [
                'collected' => $school->formatMoney((int) Payment::where('status', 'Succeeded')->sum('amount_minor')),
                'outstanding' => $school->formatMoney((int) Invoice::where('status', 'Unpaid')->sum('total_minor')),
            ],
        ]);
    }

    public function feeStore(Request $request)
    {
        $this->must('invoices.create');
        $cur = Tenant::school()->currency;
        $data = $request->validate(
            ['name' => 'required|string|max:120', 'amount' => ['required', 'numeric', 'min:0', Money::rule($cur)]],
            ['amount.decimal' => __('payments.amount_decimals', ['decimals' => Money::decimals($cur), 'currency' => $cur])]
        );
        FeeItem::create(['name' => $data['name'], 'amount_minor' => Money::toMinor($data['amount'], Tenant::school()->currency)]);

        return $this->ok('Fee added.');
    }

    public function invoice(Application $application)
    {
        $this->must('invoices.create');

        // An invoice with no fee items is saved at zero, and stays Unpaid. Stop it here with a clear message.
        if (! FeeItem::where('amount_minor', '>', 0)->exists()) {
            return back()->with('error', 'Add a fee item with an amount on the Finance screen before creating an invoice.');
        }

        Finance::invoiceFor($application);

        return $this->ok('Invoice created.');
    }

    public function setDueDate(Request $request, Invoice $invoice)
    {
        $this->must('invoices.edit');
        $data = $request->validate(['due_on' => 'required|date']);
        Finance::setDueDate($invoice, $data['due_on']);

        return back();
    }

    public function manualPayment(Request $request, Invoice $invoice)
    {
        $this->must('payments.create');
        $cur = Tenant::school()->currency;
        $data = $request->validate([
            'method' => 'required|in:cash,bank_transfer,card',
            'reference' => 'required|string|max:60',
            'amount' => ['nullable', 'numeric', 'min:0.001', Money::rule($cur)],
        ], [
            'amount.decimal' => __('payments.amount_decimals', ['decimals' => Money::decimals($cur), 'currency' => $cur]),
        ]);

        // No amount means the whole balance (the old behaviour). A part payment cannot go over what is owed.
        $balance = CreditNotes::balance($invoice);
        if ($balance <= 0) {
            return back()->with('error', 'This invoice has nothing left to pay.');
        }
        $minor = filled($data['amount'] ?? null)
            ? Money::toMinor($data['amount'], Tenant::school()->currency)
            : $balance;
        if ($minor > $balance) {
            return back()->with('error', 'The amount is more than the balance due ('.Money::format($balance, Tenant::school()->currency).').');
        }

        Finance::recordPayment($invoice, $minor, $data['method'], $data['reference']);

        return $this->ok($minor < $balance ? 'Part payment recorded. The balance is still open.' : 'Payment recorded.');
    }

    public function refund(Payment $payment)
    {
        $this->must('payments.refund');
        Finance::refund($payment);

        return $this->ok('Payment refunded.');
    }
}
