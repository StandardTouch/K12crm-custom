<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveUrlSchool;
use App\Models\Application;
use App\Models\DiscountRule;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Sis\Enrollment;
use App\Models\Student;
use App\Services\Deposits;
use App\Services\InvoiceBuilder;
use App\Services\InvoicePdf;
use App\Services\Pdf;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Raising an invoice from Finance for any student, and the invoice PDF. */
class InvoiceController extends Controller
{
    public function create(Request $request)
    {
        $this->must('invoices.create');
        $school = Tenant::school();
        $currency = $school->currency;
        $q = trim((string) $request->query('q', ''));
        $current = (int) substr((string) $school->academic_year, 0, 4) ?: (int) now()->format('Y');

        $app = null;
        $student = null;
        if ($request->query('application')) {
            $app = Application::findOrFail((int) $request->query('application'));
            $student = $app->student;
        } elseif ($request->query('student')) {
            $student = Student::findOrFail((int) $request->query('student'));
        }

        $gradeId = null;
        $year = $app?->academic_year ?? $current;
        if ($student) {
            $gradeId = $app?->grade_id
                ?? Enrollment::where('student_id', $student->id)->where('status', 'active')->latest('starts_on')->value('grade_id')
                ?? Application::where('student_id', $student->id)->latest('id')->value('grade_id');
        }
        $gradeId = $request->query('grade_id') ? (int) $request->query('grade_id') : $gradeId;
        $year = $request->query('academic_year') ? (int) $request->query('academic_year') : (int) $year;
        $suggested = $student ? InvoiceBuilder::suggestedRuleIds($student) : [];

        return Inertia::render('Finance/InvoiceCreate', [
            'q' => $q,
            'students' => mb_strlen($q) >= 2
                ? Student::where(fn ($w) => $w->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%"))
                    ->with('family:id,name')->limit(20)->get()
                    ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->fullName(), 'family' => $s->family?->name])
                : [],
            'selected' => $student ? [
                'id' => $student->id, 'name' => $student->fullName(), 'family' => $student->family?->name, 'family_id' => $student->family_id,
                'application_id' => $app?->id, 'grade_id' => $gradeId, 'academic_year' => $year,
            ] : null,
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'years' => [$current, $current + 1],
            'items' => FeeItem::forGradeAndYear($gradeId, $year)->get()->map(fn (FeeItem $f) => [
                'id' => $f->id, 'name' => $f->name, 'amount' => Money::format((int) $f->amount_minor, $currency),
                'taxable' => $f->taxable, 'is_mandatory' => $f->is_mandatory, 'frequency' => $f->frequency,
            ]),
            'rules' => DiscountRule::where('is_active', true)->orderBy('id')->get()->map(fn (DiscountRule $r) => [
                'id' => $r->id, 'label' => $r->label, 'kind' => $r->kind, 'percent' => $r->percent_bp / 100,
                'needs_approval' => $r->needs_approval, 'suggested' => in_array($r->id, $suggested),
            ]),
            'defaults' => ['fee_item_ids' => InvoiceBuilder::defaultItemIds($gradeId, $year)],
            'currency' => $currency,
            'decimals' => Money::decimals($currency),
            'vat' => $school->vat_basis_points / 100,
            'today' => now($school->timezone)->toDateString(),
        ]);
    }

    /** The lines and totals the invoice would have. Nothing is saved. */
    public function preview(Request $request)
    {
        $this->must('invoices.create');
        $in = $this->payload($request);
        $quote = InvoiceBuilder::quote($in);
        $currency = Tenant::school()->currency;
        $format = fn (int $m) => Money::format($m, $currency);
        $totals = $quote['totals'];
        $credit = min($totals['total'], Deposits::availableFor($in['student']->id, $in['application']?->id, $in['academic_year']));
        $totals['credit'] = -$credit;
        $totals['total'] -= $credit;

        return response()->json([
            'lines' => collect($quote['lines'])->map(fn ($l) => [
                'description' => \App\Support\LineText::show($l['description']), 'amount' => $format($l['amount_minor']), 'status' => $l['status'],
                'taxable' => $l['taxable'], 'kind' => $l['kind'],
            ])->values(),
            'totals' => collect($totals)->map(fn ($v) => $format($v)),
            'creditMinor' => $credit,
            'discountMinor' => $totals['discount'],
            'pendingMinor' => $totals['pending_discount'],
            'feeTotal' => (int) collect($quote['lines'])->where('kind', 'fee')->sum('amount_minor'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('invoices.create');
        $key = $request->validate(['request_id' => 'nullable|string|max:60'])['request_id'] ?? null;
        $invoice = InvoiceBuilder::issue($this->payload($request), $request->user()->id, $key ? 'manual:'.$key : null);
        $pending = $invoice->lines()->where('status', 'pending')->count();

        return redirect((ResolveUrlSchool::isStaffUrl($request) ? '/s/'.Tenant::school()->slug : '').'/finance')
            ->with('success', __('finance.invoice_created').($pending ? ' '.__('finance.discount_pending', ['count' => $pending]) : ''));
    }

    public function pdf(Invoice $invoice)
    {
        $this->must('invoices.view');

        return Pdf::render('pdf.invoice', InvoicePdf::data($invoice), $invoice->number.'.pdf');
    }

    private function payload(Request $request): array
    {
        $school = Tenant::school();
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', Tenant::id())],
            'application_id' => ['nullable', Rule::exists('applications', 'id')->where('school_id', Tenant::id())->where('student_id', $request->input('student_id'))],
            'academic_year' => 'nullable|integer|between:2020,2100',
            'fee_item_ids' => 'array',
            'fee_item_ids.*' => ['integer', Rule::exists('fee_items', 'id')->where('school_id', Tenant::id())],
            'discount_rule_ids' => 'array',
            'discount_rule_ids.*' => ['integer', Rule::exists('discount_rules', 'id')->where('school_id', Tenant::id())->where('is_active', true)],
            'extra_lines' => 'array|max:10',
            'extra_lines.*.description' => 'required|string|max:160',
            'extra_lines.*.amount' => ['required', 'numeric', 'min:0', 'max:100000000', Money::rule($school->currency)],
            'extra_lines.*.taxable' => 'boolean',
            'due_on' => 'nullable|date|after_or_equal:'.now($school->timezone)->toDateString(),
        ]);

        $app = ! empty($data['application_id']) ? Application::find($data['application_id']) : null;

        return [
            'student' => Student::findOrFail($data['student_id']),
            'application' => $app,
            'academic_year' => isset($data['academic_year']) ? (int) $data['academic_year'] : ($app?->academic_year ?? ((int) substr((string) $school->academic_year, 0, 4) ?: null)),
            'fee_item_ids' => $data['fee_item_ids'] ?? [],
            'discount_rule_ids' => $data['discount_rule_ids'] ?? [],
            'extra_lines' => collect($data['extra_lines'] ?? [])->map(fn ($l) => [
                'description' => $l['description'], 'amount_minor' => Money::toMinor((string) $l['amount'], $school->currency),
                'taxable' => (bool) ($l['taxable'] ?? true),
            ])->all(),
            'due_on' => $data['due_on'] ?? null,
        ];
    }
}
