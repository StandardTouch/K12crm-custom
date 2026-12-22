<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Invoice;
use App\Models\InvoiceStatusHistory;
use App\Models\Payment;
use App\Services\CreditNotes;
use App\Services\Finance;
use App\Services\Pipeline;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class FinanceController extends Controller
{
    public function index()
    {
        $this->must('invoices.view');
        $school = Tenant::school();
        $status = in_array(request('status'), ['Unpaid', 'Paid', 'PartiallyRefunded', 'Refunded'], true) ? request('status') : null;

        return Inertia::render('Finance/Index', [
            'vat' => $school->vat_basis_points / 100,
            'currency' => $school->currency,
            'today' => now($school->timezone)->toDateString(),
            'invoices' => Invoice::with(['application', 'student', 'family', 'creditNotes'])->withLedgerSums()->latest('id')
                ->when($status, fn ($q) => $q->where('status', $status))
                ->paginate(50)->withQueryString()->through(fn ($i) => [
                    'id' => $i->id, 'number' => $i->number, 'student' => (string) $i->student?->fullName(),
                    'ref' => $i->application?->ref_no, 'total' => $school->formatMoney($i->total_minor), 'status' => $i->status,
                    'vat' => $school->formatMoney($i->vat_minor), 'app_id' => $i->application_id, 'family_id' => $i->family_id,
                    'family_channel' => $i->family?->preferred_channel ?? 'email',
                    'balance' => $school->formatMoney($i->loadedBalance()),
                    'open' => $i->isOpen() && $i->loadedBalance() > 0,
                    'kind' => $i->kind,
                    'due_on' => $i->due_on?->toDateString(),
                    'credit_notes' => $i->creditNotes->map(fn ($c) => ['id' => $c->id, 'number' => $c->number, 'total' => $school->formatMoney($c->total_minor)])->values(),
                ]),
            'filters' => ['status' => $status],
            'payments' => Payment::with('invoice')->latest()->limit(50)->get()->map(fn ($p) => [
                'id' => $p->id, 'invoice' => $p->invoice->number, 'amount' => $school->formatMoney($p->amount_minor),
                'method' => $p->method, 'paid_on' => $p->paid_at?->toDateString(), 'status' => $p->status, 'reference' => $p->reference,
                'receipt' => in_array($p->status, Payment::REFUNDABLE, true),
                'refunded' => $p->refunded_minor > 0 ? $school->formatMoney($p->refunded_minor) : null,
                'refundable' => $school->formatMoney($p->remainingRefundable()), 'refundable_minor' => $p->remainingRefundable(),
            ]),
            'totals' => [
                'collected' => $school->formatMoney((int) Payment::whereIn('status', Payment::COUNTED)->sum(DB::raw('amount_minor - refunded_minor'))),
                'outstanding' => $school->formatMoney((int) Invoice::open()->withLedgerSums()->get()->sum(fn ($i) => $i->loadedBalance())),
            ],
        ]);
    }

    public function invoice(Application $application)
    {
        $this->must('invoices.create');

        if ($existing = Invoice::where('application_id', $application->id)->where('kind', Invoice::KIND_FEE)->first()) {
            return back()->with('error', __('finance.invoice_exists', ['number' => $existing->number]));
        }

        // With no billable items for the grade there is nothing to invoice. Stop with a clear message.
        if (! Finance::invoiceFor($application)) {
            return back()->with('error', __('finance.no_fee_items'));
        }

        return $this->ok(__('finance.invoice_created'));
    }

    public function setDueDate(Request $request, Invoice $invoice)
    {
        $this->must('invoices.edit');
        $data = $request->validate(['due_on' => 'required|date', 'reason' => 'nullable|string|max:255']);
        Finance::setDueDate($invoice, $data['due_on'], $data['reason'] ?? null);

        return back();
    }

    public function history(Invoice $invoice)
    {
        $this->must('invoices.view');

        return response()->json(InvoiceStatusHistory::where('invoice_id', $invoice->id)->with('user:id,name')->latest('id')->limit(100)->get()
            ->map(fn ($h) => [
                'type' => $h->subject_type, 'field' => $h->field, 'from' => $h->from_value, 'to' => $h->to_value,
                'reason' => $h->reason, 'user' => $h->user?->name, 'at' => $h->created_at->format('d M Y H:i'),
            ]));
    }

    public function manualPayment(Request $request, Invoice $invoice)
    {
        $this->must('payments.create');
        $cur = Tenant::school()->currency;
        $tz = Tenant::school()->timezone;
        $data = $request->validate([
            'paid_on' => ['nullable', 'date', 'before_or_equal:'.now($tz)->toDateString()],
            'method' => 'required|in:cash,bank_transfer,card',
            'reference' => 'required|string|max:60',
            'amount' => ['nullable', 'numeric', 'min:0.001', Money::rule($cur)],
        ], [
            'amount.decimal' => __('payments.amount_decimals', ['decimals' => Money::decimals($cur), 'currency' => $cur]),
        ]);

        // No amount means the whole balance (the old behaviour). A part payment cannot go over what is owed.
        $balance = CreditNotes::balance($invoice);
        if ($balance <= 0) {
            return back()->with('error', __('finance.nothing_left'));
        }
        $minor = filled($data['amount'] ?? null)
            ? Money::toMinor($data['amount'], Tenant::school()->currency)
            : $balance;
        if ($minor > $balance) {
            return back()->with('error', __('finance.over_balance', ['balance' => Money::format($balance, Tenant::school()->currency)]));
        }

        if (! $invoice->isOpen()) {
            return back()->with('error', __('finance.invoice_not_open'));
        }

        $payment = $paidAt = filled($data['paid_on'] ?? null) ? Carbon::parse($data['paid_on'], $tz)->setTimeFrom(now($tz))->utc() : null;
        $payment = Finance::recordPayment($invoice, $minor, $data['method'], $data['reference'], ['paid_at' => $paidAt]);
        if (! $payment->wasRecentlyCreated) {
            return back()->with('error', __('finance.duplicate_payment', ['amount' => Money::format($minor, Tenant::school()->currency), 'reference' => $data['reference']]));
        }

        return $this->ok($minor < $balance ? __('finance.part_payment_recorded') : __('finance.payment_recorded'));
    }

    public function refund(Request $request, Payment $payment)
    {
        $this->must('payments.refund');
        $cur = Tenant::school()->currency;
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0.001', Money::rule($cur)],
            'reason' => 'required|string|min:3|max:255',
            'request_id' => 'required|string|max:64',
        ], [
            'amount.decimal' => __('payments.amount_decimals', ['decimals' => Money::decimals($cur), 'currency' => $cur]),
        ]);
        $minor = filled($data['amount'] ?? null) ? Money::toMinor($data['amount'], $cur) : null;
        $refund = Finance::refund($payment, $minor, $data['reason'], $request->user()->id, $data['request_id']);

        return $this->ok(__('finance.refund_done', ['amount' => Tenant::school()->formatMoney($refund->amount_minor)]));
    }
}
