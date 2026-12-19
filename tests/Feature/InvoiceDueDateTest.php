<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Invoice;
use App\Services\Finance;
use App\Services\PaymentReminders;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->school = makeSchool('duedate');
    $this->finance = staffIn($this->school, 'Finance officer', 'fin@duedate.test');
    $this->viewer = staffIn($this->school, 'Admissions officer', 'adm@duedate.test');
    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$family, , $student] = familyIn($this->school, 'Due');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $app = Application::create([
        'ref_no' => 'APP-DD-1', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Payment Pending',
    ]);
    $this->invoice = Finance::invoiceFor($app);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

it('sets a due date 14 days after the invoice is issued', function () {
    $invoice = inSchool($this->school, fn () => Invoice::find($this->invoice->id));

    expect($invoice->due_on->toDateString())->toBe(now()->addDays(PaymentReminders::TERM_DAYS)->toDateString());
});

it('uses the due date the finance team sets for reminders', function () {
    $this->actingAs($this->finance)->withSession(['school_id' => $this->school->id])
        ->post("/invoices/{$this->invoice->id}/due-date", ['due_on' => '2027-01-20'])
        ->assertRedirect();

    $invoice = inSchool($this->school, fn () => Invoice::find($this->invoice->id));
    $due = inSchool($this->school, fn () => PaymentReminders::dueDates($invoice, 'Asia/Dubai'));

    expect($due[0][1]->toDateString())->toBe('2027-01-20');
});

it('keeps the due date screen to people who can edit invoices', function () {
    $this->actingAs($this->viewer)->withSession(['school_id' => $this->school->id])
        ->post("/invoices/{$this->invoice->id}/due-date", ['due_on' => '2027-01-20'])
        ->assertForbidden();
});
