<?php

use App\Models\DepositRule;
use App\Models\FeeItem;
use App\Models\Payment;
use App\Models\School;

it('accepts a 3-decimal fee amount for OMR', function () {
    [$school] = payInvoiceFor('mi-fee', 'OMR', 10000);
    $finance = staffIn($school, 'Finance officer');

    $this->actingAs($finance)->withSession(['school_id' => $school->id])
        ->post('/finance/fees', ['name' => 'Tuition', 'amount' => '1850.525'])->assertSessionHasNoErrors();

    expect(inSchool($school, fn () => FeeItem::where('name', 'Tuition')->value('amount_minor')))->toBe(1850525);
});

it('rejects 4 decimals for OMR and 3 decimals for AED', function () {
    [$omr] = payInvoiceFor('mi-rej-omr', 'OMR', 10000);
    $financeOmr = staffIn($omr, 'Finance officer');
    $this->actingAs($financeOmr)->withSession(['school_id' => $omr->id])
        ->post('/finance/fees', ['name' => 'Bad', 'amount' => '1.2345'])->assertSessionHasErrors('amount');

    [$aed] = payInvoiceFor('mi-rej-aed', 'AED', 10000);
    $financeAed = staffIn($aed, 'Finance officer');
    $this->actingAs($financeAed)->withSession(['school_id' => $aed->id])
        ->post('/finance/fees', ['name' => 'Bad', 'amount' => '1.234'])->assertSessionHasErrors('amount');
});

it('accepts a 3-decimal part payment for OMR', function () {
    [$school, , $invoice] = payInvoiceFor('mi-part', 'OMR', 50000);
    $finance = staffIn($school, 'Finance officer');

    $this->actingAs($finance)->withSession(['school_id' => $school->id])
        ->post("/invoices/{$invoice->id}/pay", ['method' => 'bank_transfer', 'reference' => 'BT-1', 'amount' => '12.345']);

    expect(inSchool($school, fn () => Payment::where('reference', 'BT-1')->value('amount_minor')))->toBe(12345);
});

it('accepts a 3-decimal deposit rule for BHD', function () {
    [$school] = payInvoiceFor('mi-dep', 'AED', 10000);
    $school->update(['currency' => 'BHD', 'country' => 'BH']);
    $admin = staffIn($school, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->post('/settings/deposits', ['amount' => '12.345', 'refundable' => true])->assertSessionHasNoErrors();

    expect(inSchool($school, fn () => DepositRule::whereNull('grade_id')->value('amount_minor')))->toBe(12345);
});

it('money inputs no longer hard-code step 0.01', function () {
    foreach (['js/Pages/Finance/Index.vue', 'js/Pages/Settings/Deposits.vue'] as $file) {
        $src = file_get_contents(resource_path($file));
        expect($src)->not->toContain('step="0.01"')->toContain('MoneyInput');
    }
});
