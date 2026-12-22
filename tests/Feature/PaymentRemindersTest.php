<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Message;
use App\Services\Finance;
use App\Services\Fees;
use App\Services\PaymentReminders;
use App\Support\Tenant;
use Carbon\Carbon;

beforeEach(function () {
    $this->school = makeSchool('payreminders');
    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, , $student] = familyIn($this->school, 'Pay');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $this->application = Application::create([
        'ref_no' => 'APP-PR-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Payment Pending',
    ]);
    $this->invoice = Finance::invoiceFor($this->application);
    // Issued on 1 Dec, so the due date is 15 Dec (14 days later).
    $this->invoice->update(['issued_at' => Carbon::parse('2026-12-01 09:00', $this->school->timezone), 'due_on' => '2026-12-15']);
    $this->invoice->refresh();
});

afterEach(fn () => Tenant::clear());

it('reminds 3 days before, on the due date and 7 days after, and nowhere else', function () {
    $day = fn (string $d) => Carbon::parse($d, $this->school->timezone);

    expect(PaymentReminders::run($day('2026-12-11')))->toBe(0)
        ->and(PaymentReminders::run($day('2026-12-12')))->toBe(1)  // due in 3 days
        ->and(PaymentReminders::run($day('2026-12-13')))->toBe(0)
        ->and(PaymentReminders::run($day('2026-12-15')))->toBe(1)  // due today
        ->and(PaymentReminders::run($day('2026-12-22')))->toBe(1)  // 7 days overdue
        ->and(PaymentReminders::run($day('2026-12-23')))->toBe(0)
        ->and(Message::count())->toBe(3);
});

it('does not send the same reminder twice on a repeat run', function () {
    $today = Carbon::parse('2026-12-15', $this->school->timezone);

    expect(PaymentReminders::run($today))->toBe(1)
        ->and(PaymentReminders::run($today))->toBe(0)
        ->and(Message::count())->toBe(1);
});

it('stops once the invoice is paid', function () {
    Finance::recordPayment($this->invoice, $this->invoice->total_minor, 'bank_transfer', 'pr-paid-1');
    $before = Message::count(); // paying can notify the family about the stage change

    expect(PaymentReminders::run(Carbon::parse('2026-12-15', $this->school->timezone)))->toBe(0)
        ->and(Message::count())->toBe($before);
});

it('uses the instalment dates when the invoice is on a plan', function () {
    Fees::planFor($this->invoice->refresh(), 2, \Illuminate\Support\Carbon::parse('2027-01-10', $this->school->timezone), 1);
    $tz = $this->school->timezone;

    $dues = PaymentReminders::dueDates($this->invoice->refresh(), $tz);

    expect(collect($dues)->map(fn ($d) => [$d[0], $d[1]->toDateString()])->all())
        ->toBe([[1, '2027-01-10'], [2, '2027-02-10']])
        ->and(PaymentReminders::run(Carbon::parse('2027-01-07', $tz)))->toBe(1);
});

it('does not remind an invoice that belongs to another school', function () {
    $other = makeSchool('payreminders-other');
    Tenant::set($other);
    expect(PaymentReminders::run(Carbon::parse('2026-12-15', $other->timezone)))->toBe(0);
    Tenant::set($this->school);
    expect(Invoice::where('status', 'Unpaid')->count())->toBe(1);
});
