<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Services\Automation;
use App\Services\Finance;
use App\Support\Tenant;

function invoiceIn($school): Invoice
{
    Tenant::set($school);
    [$family, , $student] = familyIn($school, 'Pay'.random_int(1, 99999));
    $app = Application::create([
        'ref_no' => 'APP-P-'.random_int(1, 999999), 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Payment Pending',
    ]);
    $inv = Invoice::create(['application_id' => $app->id, 'number' => 'INV-'.random_int(1, 999999), 'currency' => 'AED', 'subtotal_minor' => 10000, 'vat_minor' => 500, 'total_minor' => 10500, 'status' => 'Unpaid']);
    return $inv;
}

it('records a webhook payment once even if it arrives twice', function () {
    $school = makeSchool('alpha');
    Tenant::set($school);
    $inv = invoiceIn($school);

    Finance::recordPayment($inv, 10500, 'card', 'REF-1');
    Finance::recordPayment($inv, 10500, 'card', 'REF-1');

    expect(Payment::where('reference', 'REF-1')->count())->toBe(1);
    expect($inv->fresh()->status)->toBe('Paid');
    Tenant::clear();
});

it('refunds update the payment and invoice status', function () {
    $school = makeSchool('alpha');
    Tenant::set($school);
    $inv = invoiceIn($school);
    $p = Finance::recordPayment($inv, 10500, 'card', 'REF-2');

    Finance::refund($p);

    expect($p->fresh()->status)->toBe('Refunded')->and($inv->fresh()->status)->toBe('Refunded');
    Tenant::clear();
});

it('runs a workflow once for the same event, so a retry never repeats the action', function () {
    $school = makeSchool('alpha');
    Tenant::set($school);
    $wf = Workflow::create(['name' => 'Callback', 'trigger' => 'payment.received', 'is_active' => true,
        'actions' => [['type' => 'create_task', 'title' => 'Issue receipt', 'due_hours' => 2]]]);
    $inv = invoiceIn($school);

    Automation::fire('payment.received', $inv, ['event' => 'REF-3']);
    Automation::fire('payment.received', $inv, ['event' => 'REF-3']);

    expect(WorkflowRun::where('workflow_id', $wf->id)->count())->toBe(1);
    expect(\App\Models\Task::where('title', 'Issue receipt')->count())->toBe(1);
    Tenant::clear();
});
