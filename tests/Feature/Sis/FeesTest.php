<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Models\Invoice;
use App\Models\School;
use App\Models\Payment;
use App\Models\Sis\FeeVerification;
use App\Models\Sis\StudentGuardian;
use App\Models\Guardian;
use App\Services\Sis\Fees;
use App\Services\Sis\Slots\Slots;
use App\Services\Sis\SisRuleException;

/** One invoice of 1,000.00 with one succeeded payment of 400.00 and one failed payment of 600.00 for the child. */
function feeInvoice(School $school, $application, string $number = 'INV-0001'): Invoice
{
    return inSchool($school, function () use ($school, $application, $number) {
        $invoice = Invoice::create([
            'school_id' => $school->id, 'application_id' => $application->id, 'number' => $number, 'currency' => 'AED',
            'subtotal_minor' => 100000, 'vat_minor' => 0, 'total_minor' => 100000, 'status' => 'Unpaid', 'issued_at' => now(),
        ]);
        Payment::create([
            'school_id' => $school->id, 'invoice_id' => $invoice->id, 'amount_minor' => 40000, 'method' => 'bank_transfer',
            'reference' => 'PAY-'.$number.'-1', 'status' => 'Succeeded', 'paid_at' => now(),
        ]);
        Payment::create([
            'school_id' => $school->id, 'invoice_id' => $invoice->id, 'amount_minor' => 60000, 'method' => 'card',
            'reference' => 'PAY-'.$number.'-2', 'status' => 'Failed', 'paid_at' => now(),
        ]);

        return $invoice;
    });
}

it('shows billed, paid and balance from the CRM with the source and time', function () {
    $e = eSchool('feesum');
    [$family] = s1Family($e['school'], 'Qasim', '0506000001');
    $child = s1Child($e['school'], $family, 'Faisal', 'Qasim');
    $app = s1Application($e['school'], $child);
    feeInvoice($e['school'], $app);

    inSchool($e['school'], function () use ($child) {
        $summary = Fees::summaryFor($child);
        expect($summary['billed'])->toBe(100000)
            ->and($summary['paid'])->toBe(40000)
            ->and($summary['balance'])->toBe(60000)
            ->and($summary['source'])->toBe('crm')
            ->and($summary['asOf'])->not->toBeNull()
            ->and($summary['formatted']['balance'])->toContain('600');
    });
});

it('lets finance verify a payment once, with a reference, and refuses a payment of another child', function () {
    $e = eSchool('feesverify');
    [$family] = s1Family($e['school'], 'Rashid', '0506000002');
    $child = s1Child($e['school'], $family, 'Ali', 'Rashid');
    $other = s1Child($e['school'], $family, 'Mona', 'Rashid');
    $invoice = feeInvoice($e['school'], s1Application($e['school'], $child));
    $payment = inSchool($e['school'], fn () => Payment::where('invoice_id', $invoice->id)->where('status', 'Succeeded')->first());
    $finance = staffIn($e['school'], 'Registrar');

    inSchool($e['school'], function () use ($child, $other, $payment, $finance) {
        $row = Fees::verify($child, $payment, 'BANK-REF-9', 'Matched on statement', $finance);
        expect($row->reference)->toBe('BANK-REF-9')->and(FeeVerification::count())->toBe(1)
            ->and(Fees::summaryFor($child)['invoices'][0]['payments'][0]['verified'])->toBeTrue();

        expect(fn () => Fees::verify($child, $payment, 'again', null, $finance))->toThrow(SisRuleException::class);
        expect(fn () => Fees::verify($other, $payment, 'x', null, $finance))->toThrow(SisRuleException::class);
    });

    $this->actingAs($finance)->withSession(['school_id' => $e['school']->id])
        ->post("/sis/fees/{$child->id}/verify", ['payment_id' => $payment->id, 'reference' => 'x'])
        ->assertRedirect();
});

it('shows the fee section to the parent of the child, and hides it when the link says no view', function () {
    $e = eSchool('feesparent');
    [$family, $guardian] = s1Family($e['school'], 'Hamdan', '0506000003');
    $child = s1Child($e['school'], $family, 'Zayed', 'Hamdan');
    $hidden = s1Child($e['school'], $family, 'Rima', 'Hamdan');
    feeInvoice($e['school'], s1Application($e['school'], $child));

    inSchool($e['school'], function () use ($child, $hidden, $guardian) {
        StudentGuardian::create(['school_id' => $child->school_id, 'student_id' => $child->id, 'guardian_id' => $guardian->id, 'can_view' => true]);
        StudentGuardian::create(['school_id' => $child->school_id, 'student_id' => $hidden->id, 'guardian_id' => $guardian->id, 'can_view' => false]);

        $guardian = Guardian::find($guardian->id);
        $shown = collect(Slots::for(Slots::PARENT_SECTIONS, $guardian, $child))->map(fn ($s) => $s->key());
        $notShown = collect(Slots::for(Slots::PARENT_SECTIONS, $guardian, $hidden))->map(fn ($s) => $s->key());
        expect($shown)->toContain('fees')->and($notShown)->not->toContain('fees');
    });
});
