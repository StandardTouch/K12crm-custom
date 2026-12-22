<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Invoice;
use App\Support\Tenant;

it('gives a parent 404 when they change the application ID to another family', function () {
    $school = makeSchool('alpha');
    [$famA, $parentA] = familyIn($school, 'Alpha');
    [$famB, , $studentB] = familyIn($school, 'Bravo');
    Tenant::set($school);
    $appB = Application::create([
        'ref_no' => 'APP-X', 'student_id' => $studentB->id, 'family_id' => $famB->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027,
        'stage' => 'Application Started',
    ]);
    Tenant::clear();

    $this->actingAs($parentA, 'parent')->post('/parent/applications/'.$appB->id.'/book', ['appointment_id' => 1])->assertNotFound();
});

it('stops a parent paying another family invoice', function () {
    $school = makeSchool('alpha');
    [$famA, $parentA] = familyIn($school, 'Alpha');
    [$famB, , $studentB] = familyIn($school, 'Bravo');
    Tenant::set($school);
    $appB = Application::create([
        'ref_no' => 'APP-Y', 'student_id' => $studentB->id, 'family_id' => $famB->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027,
        'stage' => 'Payment Pending',
    ]);
    $invoice = Invoice::create(['application_id' => $appB->id, 'number' => 'INV-X', 'currency' => 'AED', 'subtotal_minor' => 100, 'vat_minor' => 5, 'total_minor' => 105, 'status' => 'Unpaid']);
    Tenant::clear();

    $this->actingAs($parentA, 'parent')->get('/parent/invoices/'.$invoice->id.'/pay')->assertNotFound();
});

it('lets a parent see their own child on the portal', function () {
    $school = makeSchool('alpha');
    [, $parent, $student] = familyIn($school, 'Alpha');

    $this->actingAs($parent, 'parent')->get('/parent')->assertOk();
    expect($student->fresh())->not->toBeNull();
});

it('gives 404 on the fake pay and HyperPay return for another family in the same school', function () {
    [$school, $parentA] = payInvoiceFor('iso-same');
    [$famB, $parentB] = familyIn($school, 'Other');
    $invoiceB = inSchool($school, fn () => Invoice::create([
        'application_id' => Application::create([
            'ref_no' => 'APP-ISO-B', 'student_id' => \App\Models\Student::where('family_id', $famB->id)->value('id'), 'family_id' => $famB->id,
            'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Payment Pending',
        ])->id, 'number' => 'INV-ISO-B', 'currency' => 'AED', 'subtotal_minor' => 100, 'vat_minor' => 0, 'total_minor' => 100, 'status' => 'Unpaid',
    ]));

    $this->actingAs($parentA, 'parent')->post("/parent/invoices/{$invoiceB->id}/pay", ['result' => 'success', 'attempt' => 'FAKE-X'])->assertNotFound();
    $this->actingAs($parentA, 'parent')->get("/parent/invoices/{$invoiceB->id}/hyperpay-return?id=X")->assertNotFound();
});

it('gives 404 on the fake pay and HyperPay return for an invoice in another school', function () {
    [, $parentA] = payInvoiceFor('iso-a');
    [, , $invoiceB] = payInvoiceFor('iso-b');

    $this->actingAs($parentA, 'parent')->post("/parent/invoices/{$invoiceB->id}/pay", ['result' => 'success', 'attempt' => 'FAKE-X'])->assertNotFound();
    $this->actingAs($parentA, 'parent')->get("/parent/invoices/{$invoiceB->id}/hyperpay-return?id=X")->assertNotFound();
});
