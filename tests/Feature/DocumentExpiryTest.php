<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Grade;
use App\Models\Message;
use App\Services\DocumentExpiry;
use App\Support\Tenant;
use Carbon\Carbon;

beforeEach(function () {
    $this->school = makeSchool('expiry');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->session = ['school_id' => $this->school->id];
    $this->today = Carbon::parse('2026-12-19');

    Tenant::set($this->school);
    [$family, , $student] = familyIn($this->school, 'Expiry');
    $this->application = Application::create([
        'ref_no' => 'APP-EXP-1', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Documents Pending',
    ]);
    $this->type = DocumentType::create(['name' => 'Passport', 'requires_expiry' => true]);
    Tenant::clear();
});

/** Adds a document to the test application, in the school's context. */
function docExpiring($test, ?string $date, string $status = 'Verified'): Document
{
    return inSchool($test->school, fn () => Document::create([
        'application_id' => $test->application->id, 'document_type_id' => $test->type->id,
        'file_name' => 'passport.pdf', 'status' => $status, 'expires_at' => $date,
    ]));
}

it('puts documents into expiry buckets and leaves out far dates and rejected ones', function () {
    docExpiring($this, '2026-12-10');              // expired
    docExpiring($this, '2027-01-08');              // 20 days
    docExpiring($this, '2027-02-05');              // 48 days
    docExpiring($this, '2027-03-01');              // 72 days
    docExpiring($this, '2027-06-01');              // beyond 90 days, not shown
    docExpiring($this, '2027-01-08', 'Rejected');  // rejected, not shown

    $board = inSchool($this->school, fn () => DocumentExpiry::board($this->today));
    expect($board['expired'])->toHaveCount(1)
        ->and($board['within30'])->toHaveCount(1)
        ->and($board['within60'])->toHaveCount(1)
        ->and($board['within90'])->toHaveCount(1);
});

it('marks past-dated pending and verified documents as expired, but not rejected ones', function () {
    $old = docExpiring($this, '2026-12-01', 'Verified');
    $rejected = docExpiring($this, '2026-12-01', 'Rejected');
    $future = docExpiring($this, '2027-05-01', 'Verified');

    $changed = inSchool($this->school, fn () => DocumentExpiry::markExpired($this->today));

    expect($changed)->toBe(1)
        ->and($old->fresh()->status)->toBe('Expired')
        ->and($rejected->fresh()->status)->toBe('Rejected')
        ->and($future->fresh()->status)->toBe('Verified');
});

it('sends a reminder 60 and 14 days ahead, once, and not in between', function () {
    docExpiring($this, '2027-02-17');   // 60 days ahead
    docExpiring($this, '2027-01-02');   // 14 days ahead
    docExpiring($this, '2027-01-18');   // 30 days ahead: no reminder

    $first = inSchool($this->school, fn () => DocumentExpiry::remind($this->today));
    $keys = Message::withoutGlobalScopes()->where('idempotency_key', 'like', 'doc-expiry:%')->count();
    $second = inSchool($this->school, fn () => DocumentExpiry::remind($this->today));

    expect($first)->toBe(2)
        ->and($second)->toBe(0)
        ->and($keys)->toBe(4)   // two documents, each on WhatsApp and email
        ->and(Message::withoutGlobalScopes()->where('idempotency_key', 'like', 'doc-expiry:%')->count())->toBe(4);
});

it('lets an officer set an expiry date and shows it on the board', function () {
    $doc = docExpiring($this, null, 'Pending');

    $this->actingAs($this->officer)->withSession($this->session)
        ->post('/documents/'.$doc->id.'/expiry', ['expires_at' => '2027-03-01'])->assertRedirect();
    expect(inSchool($this->school, fn () => $doc->fresh()->expires_at->toDateString()))->toBe('2027-03-01');

    $this->actingAs($this->officer)->withSession($this->session)->get('/documents/expiry')->assertOk();
});

it('keeps the expiry board inside its own school', function () {
    $other = makeSchool('expiry-other');
    $otherOfficer = staffIn($other, 'Admissions officer', 'x@expiry-other.test');
    docExpiring($this, '2027-01-08');

    $this->actingAs($otherOfficer)->withSession(['school_id' => $other->id])
        ->get('/documents/expiry')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admissions/ExpiryBoard', false)
            ->where('groups.expired', [])->where('groups.within30', []));
});
