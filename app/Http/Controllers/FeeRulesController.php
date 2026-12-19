<?php

namespace App\Http\Controllers;

use App\Models\DiscountRule;
use App\Models\Invoice;
use App\Services\Fees;
use Carbon\Carbon;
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
            'invoices' => Invoice::where('status', 'Unpaid')->latest('id')->limit(100)->get(['id', 'number', 'total_minor', 'currency']),
            'canEdit' => (bool) auth('web')->user()?->can('invoices.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('invoices.edit');
        $data = $request->validate([
            'label' => 'required|string|max:120', 'kind' => 'required|in:'.implode(',', DiscountRule::KINDS),
            'child_position' => 'nullable|integer|min:2|max:10', 'percent' => 'required|numeric|min:0|max:100',
            'needs_approval' => 'boolean',
        ]);
        DiscountRule::create([
            'label' => $data['label'], 'kind' => $data['kind'],
            'child_position' => $data['kind'] === 'sibling' ? ($data['child_position'] ?? 2) : null,
            'percent_bp' => (int) round($data['percent'] * 100), 'needs_approval' => (bool) ($data['needs_approval'] ?? false), 'is_active' => true,
        ]);

        return $this->ok('Discount rule saved.');
    }

    public function plan(Request $request, Invoice $invoice)
    {
        $this->must('invoices.edit');
        $data = $request->validate(['count' => 'required|integer|min:1|max:12', 'first_due' => 'required|date']);
        Fees::planFor($invoice, (int) $data['count'], Carbon::parse($data['first_due']));

        return $this->ok('Instalment plan saved.');
    }
}
