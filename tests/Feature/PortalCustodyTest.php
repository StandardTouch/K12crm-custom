<?php

require_once __DIR__.'/../Support/SisS1Helpers.php';

use App\Models\Invoice;
use App\Models\Sis\StudentGuardian;
use App\Services\Statements;
use Inertia\Testing\AssertableInertia;

/** One guardian who may see the older child but is restricted from the younger one, each with an application and an invoice. */
function custodyFixture(string $slug, bool $sisOn = true): array
{
    $school = s1School($slug, $sisOn);
    [$family, $guardian] = s1Family($school, 'Custody '.$slug, '0530000'.random_int(100, 999));
    $older = s1Child($school, $family, 'Omar', 'Custody');
    $younger = s1Child($school, $family, 'Nour', 'Custody');
    $appOlder = s1Application($school, $older);
    $appYounger = s1Application($school, $younger);
    $invOlder = inSchool($school, fn () => Invoice::create(['application_id' => $appOlder->id, 'number' => 'INV-O-'.random_int(1, 999999), 'currency' => 'AED', 'subtotal_minor' => 10000, 'vat_minor' => 500, 'total_minor' => 10500, 'status' => 'Unpaid', 'issued_at' => now()]));
    $invYounger = inSchool($school, fn () => Invoice::create(['application_id' => $appYounger->id, 'number' => 'INV-Y-'.random_int(1, 999999), 'currency' => 'AED', 'subtotal_minor' => 10000, 'vat_minor' => 500, 'total_minor' => 10500, 'status' => 'Unpaid', 'issued_at' => now()]));
    inSchool($school, function () use ($school, $older, $younger, $guardian) {
        StudentGuardian::create(['school_id' => $school->id, 'student_id' => $older->id, 'guardian_id' => $guardian->id, 'can_view' => true]);
        StudentGuardian::create(['school_id' => $school->id, 'student_id' => $younger->id, 'guardian_id' => $guardian->id, 'can_view' => true, 'restricted' => true, 'restricted_reason' => 'Court order']);
    });

    return compact('school', 'family', 'guardian', 'older', 'younger', 'appOlder', 'appYounger', 'invOlder', 'invYounger');
}

it('returns 404 for the restricted child on booking, checkout and pay', function () {
    $fx = custodyFixture('cust-a');
    $as = fn () => $this->actingAs($fx['guardian'], 'parent')->withSession(['school_id' => $fx['school']->id]);

    $as()->post("/parent/applications/{$fx['appYounger']->id}/book", ['appointment_id' => 1])->assertNotFound();
    $as()->post("/parent/invoices/{$fx['invYounger']->id}/checkout")->assertNotFound();
    $as()->post("/parent/invoices/{$fx['invYounger']->id}/pay")->assertNotFound();
});

it('leaves the restricted child out of fees and the statement', function () {
    $fx = custodyFixture('cust-b');

    $this->actingAs($fx['guardian'], 'parent')->withSession(['school_id' => $fx['school']->id])->get('/parent/fees')
        ->assertInertia(fn (AssertableInertia $p) => $p->has('invoices', 1)->where('invoices.0.number', $fx['invOlder']->number));

    $rows = inSchool($fx['school'], fn () => Statements::forFamily($fx['family'], null, null, $fx['guardian']->visibleStudentIds())['rows']);
    expect(collect($rows)->pluck('ref')->all())->not->toContain($fx['invYounger']->number);
});

it('keeps full family access when SIS is off', function () {
    $fx = custodyFixture('cust-off', false);

    $this->actingAs($fx['guardian'], 'parent')->withSession(['school_id' => $fx['school']->id])->get('/parent/fees')
        ->assertInertia(fn (AssertableInertia $p) => $p->has('invoices', 2));
});

it('gives a parent from another school a 404 on this school invoices', function () {
    $fx = custodyFixture('cust-c');
    $other = custodyFixture('cust-d');

    $this->actingAs($other['guardian'], 'parent')->withSession(['school_id' => $other['school']->id])
        ->post("/parent/invoices/{$fx['invOlder']->id}/checkout")->assertNotFound();
});
