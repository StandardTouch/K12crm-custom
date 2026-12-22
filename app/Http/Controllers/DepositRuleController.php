<?php

namespace App\Http\Controllers;

use App\Models\DepositRule;
use App\Models\Grade;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Rules\SchoolExists;

/** Settings > Deposits: the amount a family pays on accepting an offer, per grade or for all grades. */
class DepositRuleController extends Controller
{
    public function index()
    {
        $this->must('settings.view');

        return Inertia::render('Settings/Deposits', [
            'rules' => DepositRule::with('grade')->orderBy('id')->get()->map(fn ($r) => [
                'id' => $r->id, 'grade' => $r->grade?->name ?? __('settings.all_grades'), 'amount' => Money::format($r->amount_minor, Tenant::school()->currency),
                'refundable' => $r->refundable,
            ]),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'currency' => Tenant::school()->currency,
            'canEdit' => (bool) auth('web')->user()?->can('settings.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate([
            'grade_id' => ['nullable', 'integer', new SchoolExists('grades')], 'amount' => 'required|numeric|min:0|max:100000000', 'refundable' => 'required|boolean',
        ]);
        DepositRule::updateOrCreate(
            ['grade_id' => $data['grade_id'] ?? null],
            ['amount_minor' => Money::toMinor((string) $data['amount'], Tenant::school()->currency), 'refundable' => $data['refundable']],
        );

        return $this->ok(__('settings.deposit_saved'));
    }

    public function destroy(DepositRule $rule)
    {
        $this->must('settings.edit');
        $rule->delete();

        return $this->ok(__('settings.deposit_removed'));
    }
}
