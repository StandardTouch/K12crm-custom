<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Deposit;
use App\Models\DepositRule;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Offer;
use App\Services\Deposits;
use App\Services\Finance;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('deposits');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, $this->guardian, $student] = familyIn($this->school, 'Dep');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 500000]);
    $this->application = Application::create([
        'ref_no' => 'APP-D-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Offer Sent',
    ]);
    $this->offer = Offer::create(['application_id' => $this->application->id, 'status' => 'Sent', 'body_en' => 'x', 'body_ar' => 'y']);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

function setDeposit($test, ?int $gradeId, int $amount, bool $refundable = true): void
{
    inSchool($test->school, fn () => DepositRule::create(['grade_id' => $gradeId, 'amount_minor' => $amount, 'refundable' => $refundable]));
}

it('invoices the deposit when an offer is accepted, and prefers the grade rule over the flat one', function () {
    setDeposit($this, null, 100000);
    setDeposit($this, Grade::first()->id, 250000, false);

    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->post('/parent/offers/'.$this->offer->id.'/respond', ['decision' => 'accept'])->assertRedirect();

    $deposit = inSchool($this->school, fn () => Deposit::first());
    expect($deposit->amount_minor)->toBe(250000)
        ->and($deposit->refundable)->toBeFalse()
        ->and($deposit->status)->toBe('Invoiced');
    $line = inSchool($this->school, fn () => InvoiceLine::where('invoice_id', $deposit->invoice_id)->first());
    expect($line->description)->toBe('Deposit (non-refundable)');
});

it('marks the deposit paid once its invoice is paid, then credits it to the fee invoice', function () {
    setDeposit($this, null, 100000);
    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->post('/parent/offers/'.$this->offer->id.'/respond', ['decision' => 'accept'])->assertRedirect();

    $depositInvoice = inSchool($this->school, fn () => Invoice::find(Deposit::first()->invoice_id));
    inSchool($this->school, function () use ($depositInvoice) {
        Finance::recordPayment($depositInvoice, $depositInvoice->total_minor, 'card', 'dep-1');
    });
    expect(inSchool($this->school, fn () => Deposit::first()->status))->toBe('Applied');

    $fees = inSchool($this->school, function () {
        $app = Application::find($this->application->id);

        return Finance::invoiceFor($app);
    });
    expect($fees->lines()->count())->toBeGreaterThan(1)
        ->and(inSchool($this->school, fn () => InvoiceLine::where('invoice_id', $fees->id)->where('description', 'Deposit credit')->value('amount_minor')))->toBe(-100000)
        ->and($fees->total_minor)->toBe(500000 + 25000 - (100000 + 5000))
        ->and($fees->vat_minor)->toBe(25000 - 5000)
        ->and(inSchool($this->school, fn () => Deposit::first()->invoice_id))->toBeLessThan($fees->id)
        ->and(inSchool($this->school, fn () => Deposit::first()->status))->toBe('Applied');
});

it('refuses to refund a non-refundable deposit', function () {
    setDeposit($this, null, 80000, false);
    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->post('/parent/offers/'.$this->offer->id.'/respond', ['decision' => 'accept'])->assertRedirect();

    $depositInvoice = inSchool($this->school, fn () => Invoice::find(Deposit::first()->invoice_id));
    $payment = inSchool($this->school, fn () => Finance::recordPayment($depositInvoice, $depositInvoice->total_minor, 'card', 'dep-2'));

    expect(fn () => inSchool($this->school, fn () => Finance::refund($payment)))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'non-refundable');
});

it('invoices nothing extra when the school has no deposit', function () {
    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->post('/parent/offers/'.$this->offer->id.'/respond', ['decision' => 'accept'])->assertRedirect();

    expect(inSchool($this->school, fn () => Deposit::count()))->toBe(0);
});

it('lets only settings editors change deposits', function () {
    $this->actingAs($this->officer)->withSession($this->session)->post('/settings/deposits', ['amount' => 1000, 'refundable' => true])->assertForbidden();
    $this->actingAs($this->admin)->withSession($this->session)->post('/settings/deposits', ['amount' => 1000, 'refundable' => true])->assertRedirect();
    expect(inSchool($this->school, fn () => DepositRule::whereNull('grade_id')->value('amount_minor')))->toBe(100000);
});
