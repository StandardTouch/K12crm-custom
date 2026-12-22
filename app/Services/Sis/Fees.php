<?php

namespace App\Services\Sis;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\Sis\FeeSnapshot;
use App\Models\Sis\FeeVerification;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/**
 * Fee visibility for a student (SIS-17). A read-only projection of the CRM finance tables: invoices are the ones
 * issued against the student's applications, payments are the succeeded ones on those invoices. Every answer
 * carries its source and the time it was read.
 *
 * Not built: a live ERPNext read. Until the connector can read invoices, the source is always CRM. Finance staff
 * can mark a payment verified with a reference and a note when no connector is set (manual reconciliation).
 */
class Fees
{
    /** @return array<string, mixed> */
    public static function summaryFor(Student $student): array
    {
        Sis::assertEnabled();
        $school = Tenant::school() ?? School::findOrFail($student->school_id);
        $currency = $school->currency ?? 'AED';

        $invoices = Invoice::with('payments')
            ->where('student_id', $student->id)
            ->orderByDesc('issued_at')
            ->get();

        $billed = (int) $invoices->sum('total_minor');
        $paid = (int) $invoices->sum(fn (Invoice $i) => $i->payments->whereIn('status', Payment::COUNTED)->sum(fn ($p) => $p->amount_minor - $p->refunded_minor));
        $verified = FeeVerification::where('student_id', $student->id)->get()->keyBy('payment_id');

        $now = now();
        $payload = [
            'currency' => $currency,
            'billed' => $billed,
            'paid' => $paid,
            'balance' => $billed - $paid,
            'invoices' => $invoices->map(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->number,
                'status' => $i->status,
                'total' => (int) $i->total_minor,
                'totalFormatted' => Money::format((int) $i->total_minor, $currency),
                'balanceFormatted' => Money::format(\App\Services\CreditNotes::balance($i), $currency),
                'payable' => $i->isOpen(),
                'issuedOn' => $i->issued_at?->toDateString(),
                'dueOn' => $i->due_on?->toDateString(),
                'payments' => $i->payments->map(fn (Payment $p) => [
                    'id' => $p->id,
                    'amount' => (int) $p->amount_minor,
                    'method' => $p->method,
                    'status' => $p->status,
                    'paidOn' => $p->paid_at?->toDateString(),
                    'verified' => $verified->has($p->id),
                    'verifiedBy' => optional($verified->get($p->id))->verified_by,
                ])->values(),
            ])->values(),
        ];

        FeeSnapshot::create([
            'school_id' => $student->school_id, 'student_id' => $student->id, 'source' => 'crm',
            'payload' => ['balance' => $payload['balance'], 'billed' => $billed, 'paid' => $paid], 'fetched_at' => $now,
        ]);

        return $payload + [
            'source' => 'crm',
            'sourceLabel' => __('sis_fees.source_crm'),
            'asOf' => $now->toDateTimeString(),
            'formatted' => [
                'billed' => Money::format($billed, $currency),
                'paid' => Money::format($paid, $currency),
                'balance' => Money::format($billed - $paid, $currency),
            ],
            'verifications' => $verified->values()->map(fn (FeeVerification $v) => [
                'reference' => $v->reference, 'amount' => (int) $v->amount_minor, 'note' => $v->note,
                'verifiedOn' => $v->verified_at?->toDateString(),
            ])->values(),
        ];
    }

    /** Finance marks a succeeded payment as checked against the bank or a receipt. Repeats are refused. */
    public static function verify(Student $student, Payment $payment, string $reference, ?string $note, User $by): FeeVerification
    {
        Sis::assertEnabled();
        $belongs = Invoice::whereKey($payment->invoice_id)->where('student_id', $student->id)->exists();
        if (! $belongs) {
            throw new SisRuleException(__('sis_fees.error_not_this_student'));
        }
        if (FeeVerification::where('payment_id', $payment->id)->exists()) {
            throw new SisRuleException(__('sis_fees.error_already_verified'));
        }

        $row = FeeVerification::create([
            'school_id' => $student->school_id, 'student_id' => $student->id, 'payment_id' => $payment->id,
            'reference' => $reference, 'amount_minor' => (int) $payment->amount_minor, 'note' => $note,
            'verified_by' => $by->id, 'verified_at' => Carbon::now(),
        ]);

        SisAudit::record('fees.verify', $student, null, ['payment_id' => $payment->id, 'reference' => $reference], 'ui', $by);

        return $row;
    }
}
