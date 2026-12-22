<?php

namespace App\Http\Controllers;

use App\Models\DepositRule;
use App\Models\Grade;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use App\Rules\SchoolExists;

/** Finance > Deposits: the amount a family pays on accepting an offer, per grade or for all grades. */
class DepositRuleController extends Controller
{
    public function index()
    {
        $this->must('invoices.view');

        return Inertia::render('Finance/Deposits', [
            'rules' => DepositRule::with('grade')->orderBy('id')->get()->map(fn ($r) => [
                'id' => $r->id, 'grade' => $r->grade?->name ?? __('finance.all_grades'), 'amount' => Money::format($r->amount_minor, Tenant::school()->currency),
                'refundable' => $r->refundable,
            ]),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'currency' => Tenant::school()->currency,
            'canEdit' => (bool) auth('web')->user()?->can('invoices.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('invoices.edit');
        $cur = Tenant::school()->currency;
        $data = $request->validate([
            'grade_id' => ['nullable', 'integer', new SchoolExists('grades')],
            'amount' => ['required', 'numeric', 'min:0', 'max:100000000', Money::rule($cur)],
            'refundable' => 'required|boolean',
        ], [
            'amount.decimal' => __('payments.amount_decimals', ['decimals' => Money::decimals($cur), 'currency' => $cur]),
        ]);
        DepositRule::updateOrCreate(
            ['grade_id' => $data['grade_id'] ?? null],
            ['amount_minor' => Money::toMinor((string) $data['amount'], Tenant::school()->currency), 'refundable' => $data['refundable']],
        );

        return $this->ok(__('finance.deposit_saved'));
    }

    public function destroy(DepositRule $rule)
    {
        $this->must('invoices.edit');
        $rule->delete();

        return $this->ok(__('finance.deposit_removed'));
    }
}
