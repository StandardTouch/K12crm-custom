<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\CreditNote;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Invoice;
use App\Services\CreditNotes;
use App\Services\Finance;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('credits');
    $this->other = makeSchool('credits-other');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->viewer = staffIn($this->school, 'Finance officer', 'fin@credits.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, , $student] = familyIn($this->school, 'Cred');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $app = Application::create([
        'ref_no' => 'APP-CR-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Payment Pending',
    ]);
    $this->invoice = Finance::invoiceFor($app); // 1,000.00 + 5% VAT = 1,050.00
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

it('issues a credit note with VAT reversed, numbered CN-YY-NNNNNN, and leaves the invoice alone', function () {
    $this->actingAs($this->admin)->withSession($this->session)->post('/invoices/'.$this->invoice->id.'/credit-notes', [
        'reason' => 'Withdrew before term', 'lines' => [['description' => 'Tuition, first term', 'amount' => '400.00']],
    ])->assertRedirect();

    inSchool($this->school, function () {
        $note = CreditNote::first();
        expect($note->number)->toMatch('/^CN-\d{2}-\d{6}$/')
            ->and($note->subtotal_minor)->toBe(40000)
            ->and($note->vat_minor)->toBe(2000)
            ->and($note->total_minor)->toBe(42000)
            ->and(Invoice::find($this->invoice->id)->total_minor)->toBe($this->invoice->total_minor);
    });
});

it('recomputes the balance from payments and credit notes', function () {
    inSchool($this->school, function () {
        expect(CreditNotes::balance(Invoice::find($this->invoice->id)))->toBe(105000);
        Finance::recordPayment(Invoice::find($this->invoice->id), 20000, 'card', 'pay-1');
        CreditNotes::issue(Invoice::find($this->invoice->id), 'Goodwill', [['description' => 'Goodwill', 'amount_minor' => 30000]], null);
        expect(CreditNotes::balance(Invoice::find($this->invoice->id)))->toBe(105000 - 20000 - 31500);
    });
});

it('refuses a credit above what the invoice still allows', function () {
    $this->actingAs($this->admin)->withSession($this->session)->post('/invoices/'.$this->invoice->id.'/credit-notes', [
        'reason' => 'Too much', 'lines' => [['description' => 'All of it', 'amount' => '2000.00']],
    ])->assertSessionHasErrors('lines');
    expect(inSchool($this->school, fn () => CreditNote::count()))->toBe(0);
});

it('needs invoices.edit to issue, and gives a PDF to invoices.view', function () {
    $reviewer = staffIn($this->school, 'Academic reviewer', 'rev@credits.test');
    $this->actingAs($reviewer)->withSession($this->session)->post('/invoices/'.$this->invoice->id.'/credit-notes', [
        'reason' => 'Nope', 'lines' => [['description' => 'x', 'amount' => '1.00']],
    ])->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)->post('/invoices/'.$this->invoice->id.'/credit-notes', [
        'reason' => 'Fine', 'lines' => [['description' => 'Part', 'amount' => '10.00']],
    ])->assertRedirect();
    $note = inSchool($this->school, fn () => CreditNote::first());

    $this->actingAs($this->viewer)->withSession($this->session)->get('/credit-notes/'.$note->id.'/pdf')
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('keeps credit notes inside their own school', function () {
    expect(inSchool($this->other, fn () => CreditNote::count()))->toBe(0);
});
