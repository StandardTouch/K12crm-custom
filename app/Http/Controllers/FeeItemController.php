<?php

namespace App\Http\Controllers;

use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\InvoiceLine;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Fee setup: items priced per grade and academic year. Editing an item never changes issued invoices. */
class FeeItemController extends Controller
{
    public function index()
    {
        $this->must('invoices.view');
        $school = Tenant::school();
        $currency = $school->currency;
        $used = InvoiceLine::whereNotNull('fee_item_id')->whereIn('fee_item_id', FeeItem::pluck('id'))->distinct()->pluck('fee_item_id')->all();
        $year = (int) substr((string) $school->academic_year, 0, 4) ?: (int) now()->format('Y');

        return Inertia::render('Finance/Fees', [
            'items' => FeeItem::with('grade:id,name')->orderBy('sort_order')->orderBy('id')->get()->map(fn (FeeItem $f) => [
                'id' => $f->id, 'name' => $f->name, 'amount' => Money::format((int) $f->amount_minor, $currency),
                'amount_input' => number_format($f->amount_minor / Money::factor($currency), Money::decimals($currency), '.', ''),
                'grade_id' => $f->grade_id, 'grade' => $f->grade?->name, 'academic_year' => $f->academic_year, 'frequency' => $f->frequency,
                'taxable' => $f->taxable, 'is_mandatory' => $f->is_mandatory, 'is_active' => $f->is_active, 'used' => in_array($f->id, $used),
            ]),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'years' => [$year, $year + 1],
            'frequencies' => FeeItem::FREQUENCIES,
            'currency' => $currency,
            'decimals' => Money::decimals($currency),
            'canEdit' => (bool) auth('web')->user()?->can('invoices.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('invoices.edit');
        $data = $request->validate($this->rules(false));
        FeeItem::create($this->attributes($data));

        return $this->ok(__('finance.fee_saved'));
    }

    public function update(Request $request, FeeItem $fee)
    {
        $this->must('invoices.edit');
        $fee->update($this->attributes($request->validate($this->rules(true))));

        return $this->ok(__('finance.fee_saved'));
    }

    public function destroy(FeeItem $fee)
    {
        $this->must('invoices.edit');
        if (InvoiceLine::where('fee_item_id', $fee->id)->exists()) {
            $fee->update(['is_active' => false]);

            return $this->ok(__('finance.fee_archived'));
        }
        $fee->delete();

        return $this->ok(__('finance.fee_deleted'));
    }

    public function bulk(Request $request)
    {
        $this->must('invoices.edit');
        $common = array_intersect_key($this->rules(false), array_flip(['name', 'frequency', 'taxable', 'is_mandatory', 'academic_year']));
        $data = $request->validate($common + [
            'amounts' => 'required|array',
            'amounts.*' => ['nullable', 'numeric', 'min:0', 'max:100000000', Money::rule(Tenant::school()->currency)],
        ]);
        $gradeIds = Grade::pluck('id')->all();
        if (array_diff(array_keys($data['amounts']), $gradeIds)) {
            throw ValidationException::withMessages(['amounts' => __('finance.bad_grade')]);
        }

        $count = DB::transaction(function () use ($data) {
            $n = 0;
            foreach ($data['amounts'] as $gradeId => $amount) {
                if (filled($amount)) {
                    FeeItem::create($this->attributes(['grade_id' => (int) $gradeId, 'amount' => $amount] + $data));
                    $n++;
                }
            }

            return $n;
        });

        return $this->ok(__('finance.fees_bulk_saved', ['count' => $count]));
    }

    private function rules(bool $update): array
    {
        return [
            'name' => 'required|string|max:120',
            'amount' => ['required', 'numeric', 'min:0', 'max:100000000', Money::rule(Tenant::school()->currency)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('school_id', Tenant::id())],
            'academic_year' => 'nullable|integer|between:2020,2100',
            'frequency' => 'sometimes|required|in:'.implode(',', FeeItem::FREQUENCIES),
            'taxable' => 'boolean',
            'is_mandatory' => 'boolean',
        ] + ($update ? ['is_active' => 'boolean'] : []);
    }

    private function attributes(array $data): array
    {
        $out = [
            'name' => $data['name'],
            'amount_minor' => Money::toMinor((string) $data['amount'], Tenant::school()->currency),
            'grade_id' => $data['grade_id'] ?? null,
            'academic_year' => $data['academic_year'] ?? null,
            'frequency' => $data['frequency'] ?? 'annual',
            'taxable' => (bool) ($data['taxable'] ?? true),
            'is_mandatory' => (bool) ($data['is_mandatory'] ?? true),
        ];
        if (array_key_exists('is_active', $data)) {
            $out['is_active'] = (bool) $data['is_active'];
        }

        return $out;
    }
}
