<?php

use App\Models\Alumnus;
use App\Models\Application;
use App\Models\Campus;
use App\Models\Deposit;
use App\Models\DiscountRule;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\ReenrolmentRecord;
use App\Models\Student;
use App\Services\Finance;
use App\Services\InvoiceBuilder;
use App\Services\InvoicePdf;
use App\Services\Reenrolment;
use App\Support\Access;
use App\Support\Tenant;

/** School with staff and one child applying for 2027. The school is left as the current tenant. */
function world(string $slug, array $change = []): object
{
    $s = makeSchool($slug);
    if ($change) {
        $s->update($change);
        $s = $s->fresh();
    }
    $w = (object) [
        'school' => $s, 'session' => ['school_id' => $s->id],
        'admin' => staffIn($s, 'School administrator'), 'finance' => staffIn($s, 'Finance officer'),
        'principal' => staffIn($s, 'Principal'), 'officer' => staffIn($s, 'Admissions officer'),
    ];
    [$w->family, $w->guardian, $w->student] = familyIn($s, 'Fee'.random_int(1, 99999));
    Tenant::set($s);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($s->id);

    return $w;
}

function appFor(Student $student, int $year = 2027, string $stage = 'Offer Sent'): Application
{
    return Application::create([
        'ref_no' => 'APP-F-'.random_int(1, 9999999), 'student_id' => $student->id, 'family_id' => $student->family_id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => $year, 'stage' => $stage,
    ]);
}

it('invoices only mandatory items for the application grade and year, with VAT on taxable lines only', function () {
    $w = world('fee-grade', ['currency' => 'OMR', 'country' => 'OM']);
    $other = Grade::create(['name' => 'Grade 4', 'sort_order' => 4]);
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 1850500, 'grade_id' => Grade::first()->id]);
    FeeItem::create(['name' => 'Books', 'amount_minor' => 200000, 'taxable' => false]);
    FeeItem::create(['name' => 'Other grade', 'amount_minor' => 1000, 'grade_id' => $other->id]);
    FeeItem::create(['name' => 'Other year', 'amount_minor' => 1000, 'academic_year' => 2028]);
    FeeItem::create(['name' => 'Optional', 'amount_minor' => 1000, 'is_mandatory' => false]);

    $invoice = Finance::invoiceFor(appFor($w->student));

    expect($invoice->lines()->pluck('description')->all())->toBe(['Tuition', 'Books'])
        ->and($invoice->vat_minor)->toBe(92525)
        ->and($invoice->total_minor)->toBe(2143025)
        ->and($invoice->student_id)->toBe($w->student->id)
        ->and($invoice->family_id)->toBe($w->family->id);
});

it('keeps an approval discount out of the total until a second person approves it', function () {
    $w = world('fee-approve');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $rule = DiscountRule::create(['label' => 'Staff', 'kind' => 'staff', 'percent_bp' => 1000, 'needs_approval' => true, 'is_active' => true]);
    $invoice = InvoiceBuilder::issue(['student' => $w->student, 'fee_item_ids' => FeeItem::pluck('id')->all(), 'discount_rule_ids' => [$rule->id]], null);
    $line = $invoice->lines()->where('kind', 'discount')->first();
    expect($invoice->total_minor)->toBe(105000)->and($line->status)->toBe('pending');
    App\Services\Fees::planFor($invoice, 2, now()->addMonth());

    $url = "/invoices/{$invoice->id}/lines/{$line->id}/approve";
    $this->actingAs($w->finance)->withSession($w->session)->post($url)->assertForbidden();
    $this->actingAs($w->principal)->withSession($w->session)->post($url)->assertRedirect();
    Tenant::set($w->school);

    expect($invoice->fresh()->total_minor)->toBe(94500)
        ->and((int) $invoice->installments()->sum('amount_minor'))->toBe(94500)
        ->and($invoice->histories()->where('field', 'discount')->count())->toBe(1);
});

it('applies the sibling rule to the second child only, and two discounts never go below zero', function () {
    $w = world('fee-sibling');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    DiscountRule::create(['label' => 'Sibling', 'kind' => 'sibling', 'child_position' => 2, 'percent_bp' => 1000, 'needs_approval' => false, 'is_active' => true]);
    $second = Student::create(['family_id' => $w->family->id, 'first_name' => 'Two', 'last_name' => 'Kid', 'date_of_birth' => '2020-01-01']);

    expect(Finance::invoiceFor(appFor($w->student))->total_minor)->toBe(105000)
        ->and(Finance::invoiceFor(appFor($second))->total_minor)->toBe(94500);

    $a = DiscountRule::create(['label' => 'A', 'kind' => 'staff', 'percent_bp' => 7000, 'needs_approval' => false, 'is_active' => true]);
    $b = DiscountRule::create(['label' => 'B', 'kind' => 'scholarship', 'percent_bp' => 7000, 'needs_approval' => false, 'is_active' => true]);
    $quote = InvoiceBuilder::quote(['fee_item_ids' => FeeItem::pluck('id')->all(), 'discount_rule_ids' => [$a->id, $b->id]]);
    expect($quote['totals']['total'])->toBe(0)->and($quote['totals']['discount'])->toBe(100000);
});

it('manages fee items: bulk per grade, 3 decimals, archive or delete, and isolation', function () {
    $w = world('fee-items', ['currency' => 'OMR', 'country' => 'OM']);
    $grade = Grade::first();
    $this->actingAs($w->finance)->withSession($w->session)
        ->post('/finance/fees/bulk', ['name' => 'Tuition', 'frequency' => 'annual', 'amounts' => [$grade->id => '1850.525']])->assertRedirect()->assertSessionHasNoErrors();
    Tenant::set($w->school);
    $item = FeeItem::first();
    expect($item->amount_minor)->toBe(1850525)->and($item->grade_id)->toBe($grade->id);

    InvoiceBuilder::issue(['student' => $w->student, 'fee_item_ids' => [$item->id]], null);
    $this->actingAs($w->finance)->withSession($w->session)->delete('/finance/fees/'.$item->id)->assertRedirect();
    $this->actingAs($w->officer)->withSession($w->session)->delete('/finance/fees/'.$item->id)->assertForbidden();
    $this->actingAs($w->finance)->withSession($w->session)->get('/finance/fees')->assertOk();
    Tenant::set($w->school);
    expect($item->fresh()->is_active)->toBeFalse();

    $b = world('fee-items-b');
    $foreign = FeeItem::create(['name' => 'B', 'amount_minor' => 1]);
    $foreignGrade = Grade::first();
    $this->actingAs($w->finance)->withSession($w->session)->delete('/finance/fees/'.$foreign->id)->assertNotFound();
    $this->actingAs($w->finance)->withSession($w->session)
        ->post('/finance/fees', ['name' => 'X', 'amount' => '1', 'frequency' => 'annual', 'grade_id' => $foreignGrade->id])->assertSessionHasErrors('grade_id');
});

it('lets Finance preview and issue an invoice, and refuses other roles and schools', function () {
    $w = world('fee-create');
    $item = FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $body = ['student_id' => $w->student->id, 'fee_item_ids' => [$item->id], 'extra_lines' => [['description' => 'Trip', 'amount' => '50', 'taxable' => false]], 'request_id' => 'r1'];

    $this->actingAs($w->finance)->withSession($w->session)->get('/finance/invoices/create?student='.$w->student->id)->assertOk();
    $this->actingAs($w->officer)->withSession($w->session)->get('/finance/invoices/create')->assertForbidden();
    $this->actingAs($w->finance)->withSession($w->session)->postJson('/finance/invoices/preview', $body)->assertOk()->assertJsonPath('totals.total', 'AED 1,100.00');
    Tenant::set($w->school);
    expect(Invoice::count())->toBe(0);
    $this->actingAs($w->finance)->withSession($w->session)->post('/finance/invoices', $body)->assertRedirect('/finance');
    $this->actingAs($w->finance)->withSession($w->session)->post('/finance/invoices', $body)->assertRedirect('/finance');
    Tenant::set($w->school);
    expect(Invoice::count())->toBe(1)->and(Invoice::first()->total_minor)->toBe(110000);
    $invoice = Invoice::first();
    $this->actingAs($w->finance)->withSession($w->session)->get('/finance')->assertOk();
    $this->actingAs($w->finance)->withSession($w->session)->get('/finance/rules')->assertOk();

    $b = world('fee-create-b');
    $this->actingAs($b->finance)->withSession($b->session)->get('/finance/invoices/create?student='.$w->student->id)->assertNotFound();
    $this->actingAs($b->finance)->withSession($b->session)->get('/invoices/'.$invoice->id.'/pdf')->assertNotFound();
});

it('prints a bilingual tax invoice for staff and the own family only', function () {
    $w = world('fee-pdf', ['currency' => 'OMR', 'country' => 'OM', 'settings' => ['setup' => [], 'vat_number' => 'OM123456']]);
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 1850500]);
    FeeItem::create(['name' => 'Books', 'amount_minor' => 200000, 'taxable' => false]);
    $invoice = Finance::invoiceFor(appFor($w->student));

    $html = view('pdf.invoice', InvoicePdf::data($invoice) + ['fontPath' => '', 'lang' => 'en', 'dir' => 'ltr'])->render();
    expect($html)->toContain('Tax invoice')->toContain('OM123456')->toContain('OMR 2,143.025')->toContain('Exempt');

    $this->actingAs($w->finance)->withSession($w->session)->get('/invoices/'.$invoice->id.'/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($w->guardian, 'parent')->withSession($w->session)->get('/parent/invoices/'.$invoice->id.'/pdf')->assertOk();
    [, $other] = familyIn($w->school, 'Other');
    $this->actingAs($other, 'parent')->withSession($w->session)->get('/parent/invoices/'.$invoice->id.'/pdf')->assertNotFound();
});

it('raises one re-enrolment deposit invoice, payable, and credits it to the same year only', function () {
    $w = world('fee-reenrol');
    appFor($w->student, 2026, 'Enrolled');
    $cycle = Reenrolment::openCycle(2027, null, null, 100000);
    $record = $cycle->records()->first();
    Reenrolment::confirm($record, false, null);
    expect(fn () => Reenrolment::confirm($record, false, null))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);

    $invoice = Invoice::where('kind', 'reenrolment')->sole();
    expect($invoice->application_id)->toBeNull()->and($invoice->total_minor)->toBe(105000)
        ->and($record->fresh()->invoice_id)->toBe($invoice->id)
        ->and(Deposit::sole()->refundable)->toBeFalse();
    $this->actingAs($w->guardian, 'parent')->withSession($w->session)->get('/parent/fees')->assertOk()
        ->assertInertia(fn ($p) => $p->component('Parent/Fees', false)->has('invoices', 1));
    $this->actingAs($w->guardian, 'parent')->withSession($w->session)->get('/parent/invoices/'.$invoice->id.'/pay')->assertOk();
    [, $other] = familyIn($w->school, 'Other');
    $this->actingAs($other, 'parent')->withSession($w->session)->get('/parent/invoices/'.$invoice->id.'/pay')->assertNotFound();

    Tenant::set($w->school);
    Finance::recordPayment($invoice, 105000, 'card', 're-1');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 500000]);
    $next = InvoiceBuilder::issue(['student' => $w->student, 'academic_year' => 2028, 'fee_item_ids' => FeeItem::pluck('id')->all()], null);
    $fee = InvoiceBuilder::issue(['student' => $w->student, 'academic_year' => 2027, 'fee_item_ids' => FeeItem::pluck('id')->all()], null);
    expect($next->total_minor)->toBe(525000)->and($fee->total_minor)->toBe(420000);
});

it('closes, reopens and reminds, lets staff record answers and limits invitations to chosen grades', function () {
    $w = world('fee-window');
    appFor($w->student, 2026, 'Enrolled');
    $w->family->update(['preferred_language' => 'ar', 'preferred_channel' => 'email']);
    $cycle = Reenrolment::openCycle(2027, null, null, 0, [Grade::first()->id]);
    $record = $cycle->records()->sole();
    expect(Reenrolment::send($record, $w->admin->id))->toBeTrue()
        ->and(Message::where('idempotency_key', 'reenrol:'.$record->id)->value('subject'))->toContain('تأكيد');
    expect(Reenrolment::remind($cycle, $w->admin->id))->toBe(1)->and(Reenrolment::remind($cycle, $w->admin->id))->toBe(0);

    $this->actingAs($w->finance)->withSession($w->session)->post("/reenrolment/cycles/{$cycle->id}/close")->assertForbidden();
    $this->actingAs($w->admin)->withSession($w->session)->post("/reenrolment/cycles/{$cycle->id}/close")->assertRedirect();
    $this->actingAs($w->guardian, 'parent')->withSession($w->session)->post("/parent/reenrolment/{$record->id}/confirm")->assertStatus(422);
    $this->actingAs($w->admin)->withSession($w->session)->post("/reenrolment/records/{$record->id}/answer", ['status' => 'Confirmed'])->assertRedirect();
    Tenant::set($w->school);
    expect($record->fresh()->answered_by)->toBe($w->admin->id);

    $b = world('fee-window-b');
    $this->actingAs($b->admin)->withSession($b->session)->post("/reenrolment/cycles/{$cycle->id}/close")->assertNotFound();
    $this->actingAs($b->admin)->withSession($b->session)->delete("/reenrolment/records/{$record->id}")->assertNotFound();
});

it('records, withdraws and protects alumni consent', function () {
    $w = world('fee-alumni');
    $a = Alumnus::create(['name' => 'Old Pupil', 'contact_email' => 'old@example.test']);
    $this->actingAs($w->admin)->withSession($w->session)->post("/alumni/{$a->id}/consent", ['consent' => true, 'source' => 'phone'])->assertRedirect()->assertSessionHasNoErrors();
    Tenant::set($w->school);
    expect($a->fresh()->contact_consent)->toBeTrue()->and($a->fresh()->consent_by)->toBe($w->admin->id);
    $this->actingAs($w->admin)->withSession($w->session)->post("/alumni/{$a->id}/consent", ['consent' => false])->assertRedirect();
    Tenant::set($w->school);
    expect($a->fresh()->contact_consent)->toBeFalse()->and($a->fresh()->consent_source)->toBeNull();
    $this->actingAs($w->officer)->withSession($w->session)->delete("/alumni/{$a->id}")->assertForbidden();
    $b = world('fee-alumni-b');
    $this->actingAs($b->admin)->withSession($b->session)->delete("/alumni/{$a->id}")->assertNotFound();
});

it('gives Finance officer the inbox and the message action, with manual payment dates', function () {
    $w = world('fee-officer');
    expect(Access::expand(Access::ROLES['Finance officer']))->toContain('inbox.create')->not->toContain('discounts.approve')
        ->and(Access::expand(Access::ROLES['Principal']))->toContain('discounts.approve');
    FeeItem::create(['name' => 'Tuition', 'amount_minor' => 100000]);
    $invoice = Finance::invoiceFor(appFor($w->student));

    $this->actingAs($w->finance)->withSession($w->session)->post("/invoices/{$invoice->id}/message", ['channel' => 'email', 'body' => 'Hello'])->assertRedirect()->assertSessionHasNoErrors();
    $future = now('Asia/Dubai')->addDays(2)->toDateString();
    $this->actingAs($w->finance)->withSession($w->session)->post("/invoices/{$invoice->id}/pay", ['method' => 'cash', 'reference' => 'c1', 'paid_on' => $future])->assertSessionHasErrors('paid_on');
    $past = now('Asia/Dubai')->subDays(3)->toDateString();
    $this->actingAs($w->finance)->withSession($w->session)->post("/invoices/{$invoice->id}/pay", ['method' => 'cash', 'reference' => 'c1', 'paid_on' => $past])->assertSessionHasNoErrors();
    Tenant::set($w->school);
    expect($invoice->payments()->first()->paid_at->setTimezone('Asia/Dubai')->toDateString())->toBe($past);

    $this->actingAs($w->finance)->withSession($w->session)->post('/finance/deposits', ['amount' => 1000, 'refundable' => true])->assertRedirect();
    $this->actingAs($w->officer)->withSession($w->session)->post('/finance/deposits', ['amount' => 1000, 'refundable' => true])->assertForbidden();
    $this->actingAs($w->admin)->withSession($w->session)->get('/settings/deposits')->assertRedirect('/finance/deposits');
});
