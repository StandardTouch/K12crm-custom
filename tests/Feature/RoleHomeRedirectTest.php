<?php

use App\Models\Application;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Sis\Slots\HomeWidgets\CareInboxWidget;
use App\Services\Sis\Slots\Slots;
use Illuminate\Support\Carbon;

function rhSchool(string $slug, bool $sis = true)
{
    $school = makeSchool($slug);
    $school->update(['sis_enabled' => $sis]);

    return $school;
}

function rhInvoice($school, array $overrides = []): Invoice
{
    [, , $student] = familyIn($school);

    return inSchool($school, fn () => Invoice::create(array_merge([
        'application_id' => Application::create(['family_id' => $student->family_id, 'student_id' => $student->id, 'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Draft', 'ref_no' => 'APP-'.uniqid()])->id,
        'number' => 'INV-'.uniqid(), 'currency' => 'AED', 'status' => 'Unpaid', 'subtotal_minor' => 1000, 'vat_minor' => 0, 'total_minor' => 1000,
        'due_on' => now()->subDays(5)->toDateString(), 'issued_at' => now(),
    ], $overrides)));
}

it('sends each role to its own home', function (string $role, string $home) {
    $school = rhSchool('rh');
    $user = staffIn($school, $role);

    $this->actingAs($user)->get('/')->assertRedirect($home);
})->with([
    ['Finance officer', '/home/finance'],
    ['Academic reviewer', '/applications'],
    ['Forms designer', '/forms'],
    ['Teacher', '/sis'],
    ['Nurse', '/sis'],
    ['Counsellor', '/sis'],
    ['Safeguarding lead', '/sis'],
    ['Registrar', '/sis/registrar'],
    ['Group administrator', '/group'],
]);

it('keeps the dashboard for admissions, and shows no-home otherwise', function () {
    $school = rhSchool('rh2', false);

    $this->actingAs(staffIn($school, 'Admissions officer'))->get('/')->assertInertia(fn ($p) => $p->component('Dashboard'));
    $this->actingAs(staffIn($school, 'Teacher'))->get('/')->assertInertia(fn ($p) => $p->component('Home/NoHome')->where('isStudent', false));
    $this->actingAs(staffIn($school, 'Student'))->get('/')->assertInertia(fn ($p) => $p->component('Home/NoHome')->where('isStudent', true));
    $this->actingAs(staffIn($school, 'Marketing manager'))->get('/')
        ->assertInertia(fn ($p) => $p->component('Dashboard')->where('auth.can', fn ($can) => $can['marketing.view'] === true));
});

it('keeps the school prefix, and only opens admissions for those allowed', function () {
    $school = rhSchool('rh3');

    $this->actingAs(staffIn($school, 'Finance officer'))->get('/s/rh3/')->assertRedirect('/s/rh3/home/finance');
    $this->actingAs(staffIn($school, 'Group administrator'))->get('/?admissions=1')->assertInertia(fn ($p) => $p->component('Dashboard'));
    $this->actingAs(staffIn($school, 'Teacher'))->get('/?admissions=1')->assertRedirect('/sis');
});

it('counts only this school on the finance home', function () {
    $a = rhSchool('rh-a');
    $b = rhSchool('rh-b');
    rhInvoice($a);
    rhInvoice($b);
    $officer = staffIn($a, 'Finance officer');

    $this->actingAs($officer)->get('/home/finance')->assertInertia(fn ($p) => $p->component('Home/Finance')->where('overdue.count', 1)->where('overdue.total', 'AED 10.00'));
    $this->get('/s/rh-b/home/finance')->assertNotFound();
    $this->actingAs(staffIn($a, 'Admissions officer'))->get('/home/finance')->assertForbidden();
});

it('counts collections by the school day', function () {
    Carbon::setTestNow(Carbon::parse('2026-03-10 12:00', 'Asia/Dubai')->utc());
    $school = rhSchool('rh-day');
    $invoice = rhInvoice($school);
    inSchool($school, function () use ($invoice) {
        foreach (['2026-03-09 23:30' => 500, '2026-03-10 00:30' => 700] as $at => $amount) {
            $payment = Payment::create(['invoice_id' => $invoice->id, 'amount_minor' => $amount, 'status' => 'Succeeded', 'method' => 'cash', 'reference' => "R$amount"]);
            $payment->forceFill(['created_at' => Carbon::parse($at, 'Asia/Dubai')->utc()])->save();
        }
    });

    $this->actingAs(staffIn($school, 'Finance officer'))->get('/home/finance')
        ->assertInertia(fn ($p) => $p->where('collected_today', 'AED 7.00'));
    Carbon::setTestNow();
});

it('shows the care inbox to care roles only', function () {
    $school = rhSchool('rh-care');

    // Asked of the slot list itself: the older "My day" widget on /sis uses MySQL-only SQL.
    $keys = fn (string $role) => inSchool($school, function () use ($school, $role) {
        $user = staffIn($school, $role);
        \App\Support\Tenant::set($school);

        return collect(Slots::for(Slots::HOME_WIDGETS, $user))->map->key()->all();
    });

    expect($keys('Nurse'))->toContain('care_inbox')->and($keys('Teacher'))->not->toContain('care_inbox');
    $nurse = \App\Models\User::where('email', 'nurse@rh-care.test')->sole();
    inSchool($school, function () use ($nurse) {
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(\App\Support\Tenant::id());
        expect((new CareInboxWidget)->props($nurse->fresh())['counts'])->toHaveKeys(['active_alerts', 'visits_today']);
    });
});
