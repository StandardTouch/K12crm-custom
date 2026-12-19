<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Payment;
use App\Services\CreditNotes;
use App\Services\Finance;
use App\Services\Statements;
use App\Support\Tenant;
use Carbon\Carbon;

beforeEach(function () {
    $this->school = makeSchool('receipts');
    $this->other = makeSchool('receipts-other');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@receipts.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, $this->guardian, $student] = familyIn($this->school, 'Rec');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $app = Application::create([
        'ref_no' => 'APP-RC-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Payment Pending',
    ]);
    $this->invoice = Finance::invoiceFor($app); // 1,000.00 + 5% VAT = 1,050.00
    $this->payment = Finance::recordPayment($this->invoice, 50000, 'bank_transfer', 'rc-pay-1');

    [$otherFamily, $otherGuardian, $otherStudent] = familyIn($this->school, 'Other');
    $otherApp = Application::create([
        'ref_no' => 'APP-RC-2', 'student_id' => $otherStudent->id, 'family_id' => $otherFamily->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Payment Pending',
    ]);
    $this->otherInvoice = Finance::invoiceFor($otherApp);
    $this->otherGuardian = $otherGuardian;
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

it('issues a receipt number once, and renders a bilingual PDF', function () {
    $first = $this->actingAs($this->admin)->withSession($this->session)
        ->get('/payments/'.$this->payment->id.'/receipt.pdf');
    $first->assertOk()->assertHeader('content-type', 'application/pdf');

    $number = Payment::find($this->payment->id)->receipt_number;
    expect($number)->toStartWith('RC-');

    $this->actingAs($this->admin)->withSession($this->session)
        ->get('/payments/'.$this->payment->id.'/receipt.pdf')->assertOk();

    expect(Payment::find($this->payment->id)->receipt_number)->toBe($number);
});

it('refuses a receipt for a payment that is not succeeded', function () {
    Payment::where('id', $this->payment->id)->update(['status' => 'Refunded']);

    $this->actingAs($this->admin)->withSession($this->session)
        ->get('/payments/'.$this->payment->id.'/receipt.pdf')->assertNotFound();
});

it('lets a parent download only their own receipts', function () {
    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->get('/parent/payments/'.$this->payment->id.'/receipt.pdf')->assertOk();

    $otherPayment = Finance::recordPayment($this->otherInvoice, 10000, 'cash', 'rc-other-1');

    $this->actingAs($this->guardian, 'parent')->withSession($this->session)
        ->get('/parent/payments/'.$otherPayment->id.'/receipt.pdf')->assertNotFound();
});

it('needs invoices.view for the family statement', function () {
    $this->actingAs($this->reviewer)->withSession($this->session)
        ->get('/families/'.$this->family->id.'/statement.pdf')->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->get('/families/'.$this->family->id.'/statement.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('builds a statement whose closing balance matches the invoice balance', function () {
    Tenant::set($this->school);
    CreditNotes::issue($this->invoice, 'Fee correction', [['description' => 'Part', 'amount_minor' => 10000]], null);

    $statement = Statements::forFamily($this->family);
    $invoiceBalance = CreditNotes::balance($this->invoice->refresh());

    expect($statement['closing'])->toBe($invoiceBalance)
        ->and($statement['opening'])->toBe(0)
        ->and(collect($statement['rows'])->pluck('type')->sort()->values()->all())->toBe(['credit_note', 'invoice', 'payment'])
        ->and($statement['rows'][0]['debit'])->toBe(105000)
        ->and($statement['rows'][0]['balance'])->toBe(105000);
    Tenant::clear();
});

it('opens the statement from the balance before the requested date', function () {
    Tenant::set($this->school);
    $statement = Statements::forFamily($this->family, Carbon::now()->addDay(), null);

    expect($statement['rows'])->toBe([])
        ->and($statement['opening'])->toBe(105000 - 50000)
        ->and($statement['closing'])->toBe(55000);
    Tenant::clear();
});

it('keeps statements inside their own school', function () {
    Tenant::set($this->other);
    $otherFamily = \App\Models\Family::where('name', 'Parent Other')->first();
    Tenant::clear();

    Tenant::set($this->school);
    $statement = Statements::forFamily($this->family);
    $refs = collect($statement['rows'])->pluck('ref')->unique()->values()->all();
    Tenant::clear();

    expect($refs)->toBe([$this->invoice->number])
        ->and($refs)->not->toContain($this->otherInvoice->number);
});
