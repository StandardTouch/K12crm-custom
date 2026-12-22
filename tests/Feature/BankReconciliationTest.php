<?php

use App\Models\Application;
use App\Models\BankTransaction;
use App\Models\Campus;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\BankReconciliation;
use App\Services\CreditNotes;
use App\Services\Finance;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('recon');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@recon.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, , $student] = familyIn($this->school, 'Recon');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $application = Application::create([
        'ref_no' => 'APP-RB-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Payment Pending',
    ]);
    $this->invoice = Finance::invoiceFor($application); // 1,050.00 with VAT
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

function statementCsv(string $invoiceNumber): string
{
    return "date,amount,reference\n"
        ."2026-12-10,1050.00,Transfer for {$invoiceNumber}\n"
        ."2026-12-11,-50.00,Bank fee\n"
        ."2026-12-12,abc,unreadable\n";
}

it('matches a credit line to the invoice when the reference and amount agree', function () {
    Tenant::set($this->school);
    $stats = BankReconciliation::import(statementCsv($this->invoice->number));

    expect($stats)->toMatchArray(['imported' => 1, 'matched' => 1, 'skipped' => 2, 'duplicates' => 0]);

    $line = BankTransaction::first();
    expect($line->status)->toBe('Matched')
        ->and($line->invoice_id)->toBe($this->invoice->id)
        ->and(Invoice::find($this->invoice->id)->status)->toBe('Paid')
        ->and(Payment::where('reference', 'bank:'.$line->id.':'.$this->invoice->id)->where('status', 'Succeeded')->exists())->toBeTrue();
    Tenant::clear();
});

it('does not create a second line when the same statement is imported again', function () {
    Tenant::set($this->school);
    BankReconciliation::import(statementCsv('NOPE-000'));
    $again = BankReconciliation::import(statementCsv('NOPE-000'));

    expect($again)->toMatchArray(['imported' => 0, 'duplicates' => 1])
        ->and(BankTransaction::count())->toBe(1);
    Tenant::clear();
});

it('leaves a line open when the amount is only part of the balance', function () {
    Tenant::set($this->school);
    $stats = BankReconciliation::import("date,amount,reference\n2026-12-10,500.00,{$this->invoice->number}\n");

    expect($stats['matched'])->toBe(0)
        ->and(BankTransaction::first()->status)->toBe('Unmatched')
        ->and(Invoice::find($this->invoice->id)->status)->toBe('Unpaid');
    Tenant::clear();
});

it('matches a part payment by hand, refuses more than the balance, and ignores a line', function () {
    Tenant::set($this->school);
    BankReconciliation::import("date,amount,reference\n2026-12-10,500.00,{$this->invoice->number}\n2026-12-11,75.00,Donation\n2026-12-12,2000.00,Too much\n");
    $part = BankTransaction::where('amount_minor', 50000)->first();
    $donation = BankTransaction::where('amount_minor', 7500)->first();
    $tooMuch = BankTransaction::where('amount_minor', 200000)->first();
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/finance/reconciliation/'.$tooMuch->id.'/match', ['invoice_id' => $this->invoice->id])
        ->assertStatus(422);

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/finance/reconciliation/'.$part->id.'/match', ['invoice_id' => $this->invoice->id])
        ->assertRedirect();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/finance/reconciliation/'.$donation->id.'/ignore')->assertRedirect();

    expect($part->fresh()->status)->toBe('Matched')
        ->and(Invoice::find($this->invoice->id)->status)->toBe('Unpaid')
        ->and(CreditNotes::balance(Invoice::find($this->invoice->id)))->toBe(55000)
        ->and($donation->fresh()->status)->toBe('Ignored')
        ->and($tooMuch->fresh()->status)->toBe('Unmatched');
});

it('needs payments.view to see the screen and payments.create to change it', function () {
    $this->actingAs($this->reviewer)->withSession($this->session)
        ->get('/finance/reconciliation')->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->get('/finance/reconciliation')->assertOk();
});

it('refuses a file without date and amount columns', function () {
    Tenant::set($this->school);
    expect(fn () => BankReconciliation::import("name,value\nA,1\n"))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Tenant::clear();
});
