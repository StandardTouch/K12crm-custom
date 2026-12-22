<?php

use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\BankReconciliation;
use App\Support\Tenant;

beforeEach(fn () => $this->f = ledgerFixture('bank-split', 0));
afterEach(fn () => Tenant::clear());

function openInvoice(object $f): Invoice
{
    return inSchool($f->school, fn () => Invoice::create(['application_id' => $f->app->id, 'kind' => null, 'number' => 'INV-S-'.random_int(1, 9999999),
        'currency' => 'AED', 'subtotal_minor' => 10000, 'vat_minor' => 0, 'total_minor' => 10000, 'status' => 'Unpaid']));
}

function bankLine(object $f, int $minor = 15000): BankTransaction
{
    return inSchool($f->school, fn () => BankTransaction::create(['txn_date' => '2026-12-01', 'amount_minor' => $minor, 'fingerprint' => (string) random_int(1, 999999999), 'status' => 'Unmatched']));
}

function split(object $t, object $f, BankTransaction $line, array $parts)
{
    return $t->actingAs($f->admin)->withSession($f->session)->post("/finance/reconciliation/{$line->id}/match", [
        'allocations' => array_map(fn ($p) => ['invoice_id' => $p[0]->id, 'amount' => $p[1]], $parts),
    ]);
}

it('keeps identical lines, and treats a re-import and old fingerprints as duplicates', function () {
    Tenant::set($this->f->school);
    $csv = "date,amount,reference\n2026-12-10,10.00,Same\n2026-12-10,10.00,Same\n";

    expect(BankReconciliation::import($csv))->toMatchArray(['imported' => 2, 'duplicates' => 0])
        ->and(BankReconciliation::import($csv))->toMatchArray(['imported' => 0, 'duplicates' => 2]);

    BankTransaction::create(['txn_date' => '2026-12-11', 'amount_minor' => 500, 'reference' => 'Old', 'fingerprint' => hash('sha256', '2026-12-11|500|Old'), 'status' => 'Unmatched']);
    expect(BankReconciliation::import("date,amount,reference\n2026-12-11,5.00,Old\n"))->toMatchArray(['duplicates' => 1]);
});

it('splits one line across two invoices of a family', function () {
    [$a, $b, $line] = [openInvoice($this->f), openInvoice($this->f), bankLine($this->f)];
    split($this, $this->f, $line, [[$a, '100.00'], [$b, '50.00']])->assertSessionHasNoErrors();

    inSchool($this->f->school, function () use ($a, $b, $line) {
        expect(Payment::orderBy('id')->pluck('reference')->all())->toBe(["bank:{$line->id}:{$a->id}", "bank:{$line->id}:{$b->id}"])
            ->and($line->fresh()->status)->toBe('Matched')
            ->and($a->fresh()->status)->toBe('Paid');
    });
});

it('refuses wrong totals and mixed families', function () {
    [$a, $b, $line] = [openInvoice($this->f), openInvoice($this->f), bankLine($this->f)];
    split($this, $this->f, $line, [[$a, '100.00'], [$b, '40.00']])->assertStatus(422);

    $family = familyIn($this->f->school, 'Else');
    $app = inSchool($this->f->school, fn () => \App\Models\Application::create([
        'ref_no' => 'APP-X', 'student_id' => $family[2]->id, 'family_id' => $family[0]->id,
        'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Offer Sent',
    ]));
    $other = openInvoice((object) ['school' => $this->f->school, 'app' => $app]);
    split($this, $this->f, $line, [[$a, '100.00'], [$other, '50.00']])->assertStatus(422);

    expect(inSchool($this->f->school, fn () => Payment::count()))->toBe(0);
});

it('refuses another school\'s invoice and 403 without payments.create', function () {
    $foreign = openInvoice(ledgerFixture('bank-split-other', 0));
    $line = bankLine($this->f, 5000);
    split($this, $this->f, $line, [[$foreign, '50.00']])->assertSessionHasErrors('allocations.0.invoice_id');

    $reviewer = staffIn($this->f->school, 'Academic reviewer');
    $this->actingAs($reviewer)->withSession($this->f->session)->post("/finance/reconciliation/{$line->id}/match", ['invoice_id' => 1])->assertForbidden();
});
