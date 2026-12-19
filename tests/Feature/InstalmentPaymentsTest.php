<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Fees;
use App\Services\Finance;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->school = makeSchool('instal');
    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$family, , $student] = familyIn($this->school, 'Inst');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $app = Application::create([
        'ref_no' => 'APP-IN-1', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Payment Pending',
    ]);
    $this->invoice = Finance::invoiceFor($app); // 1,050.00 with VAT
    Fees::planFor($this->invoice, 3, Carbon::parse('2027-01-01'));
});

afterEach(fn () => Tenant::clear());

it('marks instalments paid in order as money comes in, and leaves the rest due', function () {
    Finance::recordPayment(Invoice::find($this->invoice->id), 40000, 'card', 'inst-1');

    $states = Installment::orderBy('sequence')->pluck('status')->all();
    expect($states)->toBe(['Paid', 'Due', 'Due']);
});

it('does not mark a later instalment paid by paying a part of an earlier one', function () {
    Finance::recordPayment(Invoice::find($this->invoice->id), 20000, 'card', 'inst-half');

    expect(Installment::orderBy('sequence')->pluck('status')->all())->toBe(['Due', 'Due', 'Due']);
});

it('reopens an instalment when its payment is refunded', function () {
    Finance::recordPayment(Invoice::find($this->invoice->id), 40000, 'card', 'inst-a');
    Finance::recordPayment(Invoice::find($this->invoice->id), 40000, 'card', 'inst-b');
    expect(Installment::orderBy('sequence')->pluck('status')->all())->toBe(['Paid', 'Paid', 'Due']);

    Finance::refund(Payment::where('reference', 'inst-b')->first());

    expect(Installment::orderBy('sequence')->pluck('status')->all())->toBe(['Paid', 'Due', 'Due']);
});
