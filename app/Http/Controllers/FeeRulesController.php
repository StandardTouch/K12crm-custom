<?php

namespace App\Http\Controllers;

use App\Models\DiscountRule;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Services\InvoiceBuilder;
use App\Support\Money;
use App\Services\Fees;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Discount rules and instalment plans for invoices. */
class FeeRulesController extends Controller
{
    public function index()
    {
        $this->must('invoices.view');

        return Inertia::render('Finance/Rules', [
            'rules' => DiscountRule::orderBy('id')->get()->map(fn ($r) => [
                'id' => $r->id, 'label' => $r->label, 'kind' => $r->kind, 'child_position' => $r->child_position,
                'percent' => $r->percent_bp / 100, 'needs_approval' => $r->needs_approval, 'active' => $r->is_active,
            ]),
            'kinds' => DiscountRule::KINDS,
            'invoices' => Invoice::open()->latest('id')->limit(100)->get(['id', 'number', 'total_minor', 'currency']),
            'pending' => InvoiceLine::where('kind', 'discount')->where('status', 'pending')->whereHas('invoice')->with(['invoice.student'])->orderBy('id')->get()
                ->map(fn (InvoiceLine $l) => [
                    'id' => $l->id, 'invoice_id' => $l->invoice_id, 'number' => $l->invoice->number, 'student' => $l->invoice->student?->fullName(),
                    'rule' => $l->description, 'amount' => Money::format((int) $l->amount_minor, $l->invoice->currency),
                ]),
            'canApprove' => (bool) auth('web')->user()?->can('discounts.approve'),
            'selectedInvoice' => (int) request('invoice'),
            'canEdit' => (bool) auth('web')->user()?->can('invoices.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('invoices.edit');
        DiscountRule::create($this->ruleData($request) + ['is_active' => true]);

        return $this->ok(__('finance.rule_saved'));
    }

    public function update(Request $request, DiscountRule $rule)
    {
        $this->must('invoices.edit');
        $rule->update($this->ruleData($request));

        return $this->ok(__('finance.rule_saved'));
    }

    public function toggle(DiscountRule $rule)
    {
        $this->must('invoices.edit');
        $rule->update(['is_active' => ! $rule->is_active]);

        return $this->ok(__('finance.rule_toggled'));
    }

    public function approve(Invoice $invoice, int $line)
    {
        $this->must('discounts.approve');
        InvoiceBuilder::approveDiscount($invoice, $invoice->lines()->whereKey($line)->firstOrFail(), auth('web')->id());

        return $this->ok(__('finance.discount_approved'));
    }

    public function reject(Request $request, Invoice $invoice, int $line)
    {
        $this->must('discounts.approve');
        $data = $request->validate(['reason' => 'required|string|min:3|max:300']);
        InvoiceBuilder::rejectDiscount($invoice, $invoice->lines()->whereKey($line)->firstOrFail(), auth('web')->id(), $data['reason']);

        return $this->ok(__('finance.discount_rejected'));
    }

    private function ruleData(Request $request): array
    {
        $data = $request->validate([
            'label' => 'required|string|max:120', 'kind' => 'required|in:'.implode(',', DiscountRule::KINDS),
            'child_position' => 'nullable|integer|min:2|max:10', 'percent' => 'required|numeric|min:0|max:100',
            'needs_approval' => 'boolean',
        ]);

        return [
            'label' => $data['label'], 'kind' => $data['kind'],
            'child_position' => $data['kind'] === 'sibling' ? ($data['child_position'] ?? 2) : null,
            'percent_bp' => (int) round($data['percent'] * 100), 'needs_approval' => (bool) ($data['needs_approval'] ?? false),
        ];
    }

    public function plan(Request $request, Invoice $invoice)
    {
        $this->must('invoices.edit');
        $data = $request->validate(['count' => 'required|integer|min:1|max:12', 'first_due' => 'required|date']);
        Fees::planFor($invoice, (int) $data['count'], Carbon::parse($data['first_due']));

        return $this->ok(__('finance.plan_saved'));
    }
}
