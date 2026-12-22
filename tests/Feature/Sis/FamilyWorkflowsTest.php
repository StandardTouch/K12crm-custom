<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Guardian;
use App\Models\Sis\ConferenceEvent;
use App\Models\Sis\ConferenceSlot;
use App\Models\Sis\ConsentForm;
use App\Models\Sis\ConsentResponse;
use App\Models\Sis\DocumentRequest;
use App\Models\Sis\Enrollment;
use App\Models\Sis\NoticeDelivery;
use App\Models\Sis\SchoolLetter;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Services\Sis\FamilyWorkflows;
use App\Services\Sis\Slots\Slots;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

const FW_EVENT_DAY = '2026-12-22';

/** Two students (A taught by the teacher on section A, B on section B), their families, a registrar and a homeroom teacher. */
function fwFixture(): array
{
    $school = s1School('alpha', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $sectionOne = s1Section($school, $year, 'A', $campus);
    $sectionTwo = s1Section($school, $year, 'B', $campus);
    $teacher = staffIn($school, 'Teacher');
    $homeroom = staffIn($school, 'Homeroom teacher', 'hr-fw@alpha.test');
    $registrar = staffIn($school, 'Registrar', 'reg-fw@alpha.test');
    $since = Carbon::today()->subMonth()->toDateString();
    [$familyA] = s1Family($school, 'Ali', '0511111111');
    [$familyB] = s1Family($school, 'Bana', '0522222222');
    $a = s1Child($school, $familyA, 'Amal', 'Ali');
    $b = s1Child($school, $familyB, 'Bilal', 'Bana');
    inSchool($school, function () use ($teacher, $sectionOne, $since, $a, $b, $sectionTwo) {
        StaffAssignment::create(['user_id' => $teacher->id, 'section_id' => $sectionOne->id, 'role' => 'teacher', 'starts_on' => $since]);
        foreach ([[$a, $sectionOne], [$b, $sectionTwo]] as [$student, $section]) {
            $enrollment = Enrollment::create([
                'student_id' => $student->id, 'academic_year_id' => $section->academic_year_id, 'campus_id' => $section->campus_id,
                'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => $since, 'source' => 'direct',
            ]);
            SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => $since]);
        }
    });
    $guardianA = inSchool($school, fn () => Guardian::where('family_id', $familyA->id)->firstOrFail());
    $guardianB = inSchool($school, fn () => Guardian::where('family_id', $familyB->id)->firstOrFail());

    return compact('school', 'year', 'campus', 'sectionOne', 'sectionTwo', 'teacher', 'homeroom', 'registrar', 'a', 'b', 'guardianA', 'guardianB');
}

/** An event on FW_EVENT_DAY with two slots for the teacher, published by the teacher. */
function fwEvent(array $f): ConferenceEvent
{
    return inSchool($f['school'], fn () => FamilyWorkflows::publishEvent('Parent evening', FW_EVENT_DAY, [
        ['teacher_id' => $f['teacher']->id, 'starts_at' => '16:00', 'ends_at' => '16:15', 'room' => '12'],
        ['teacher_id' => $f['teacher']->id, 'starts_at' => '16:15', 'ends_at' => '16:30', 'room' => '12'],
    ], $f['teacher']));
}

beforeEach(fn () => Carbon::setTestNow(Carbon::parse('2026-12-21 08:00', 'Asia/Dubai')));
afterEach(fn () => Carbon::setTestNow());

it('lets a teacher publish slots for themselves, and refuses slots for another teacher', function () {
    $f = fwFixture();
    $this->actingAs($f['homeroom'], 'web')->withSession(['school_id' => $f['school']->id])
        ->post('/sis/family-workflows/conferences', [
            'title' => 'Parent evening', 'event_date' => FW_EVENT_DAY,
            'slots' => [['teacher_id' => $f['registrar']->id, 'starts_at' => '16:00', 'ends_at' => '16:15']],
        ])->assertSessionHasErrors('slots');
    $this->actingAs($f['homeroom'], 'web')->withSession(['school_id' => $f['school']->id])
        ->post('/sis/family-workflows/conferences', [
            'title' => 'Parent evening', 'event_date' => FW_EVENT_DAY,
            'slots' => [['teacher_id' => $f['homeroom']->id, 'starts_at' => '16:00', 'ends_at' => '16:15']],
        ])->assertRedirect();
    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->get('/sis/family-workflows')
        ->assertOk()->assertInertia(fn ($page) => $page->has('events', 1));
    $this->actingAs($f['teacher'], 'web')->withSession(['school_id' => $f['school']->id])->get('/sis/family-workflows')
        ->assertOk()->assertInertia(fn ($page) => $page->where('canViewFamilies', false)->has('letters', 0));
});

it('lets a parent book one time per child per event, and only for their own child', function () {
    $f = fwFixture();
    $event = fwEvent($f);
    $slot = inSchool($f['school'], fn () => $event->slots()->orderBy('id')->firstOrFail());
    $second = inSchool($f['school'], fn () => $event->slots()->orderBy('id')->skip(1)->firstOrFail());

    $this->actingAs($f['guardianB'], 'parent')->post("/parent/sis/conference-slots/{$slot->id}/book/{$f['a']->id}")->assertForbidden();

    $this->actingAs($f['guardianA'], 'parent')->post("/parent/sis/conference-slots/{$slot->id}/book/{$f['a']->id}")->assertSessionHas('success');
    $this->actingAs($f['guardianA'], 'parent')->post("/parent/sis/conference-slots/{$second->id}/book/{$f['a']->id}")->assertSessionHasErrors('slot');

    inSchool($f['school'], function () use ($slot, $f) {
        $booked = ConferenceSlot::find($slot->id);
        expect($booked->student_id)->toBe($f['a']->id)->and($booked->guardian_id)->not->toBeNull()->and($booked->booked_at)->not->toBeNull();
    });

    inSchool($f['school'], function () use ($f) {
        $props = Slots::find(Slots::for(Slots::PARENT_SECTIONS, $f['guardianA'], $f['a']), 'family')->props($f['guardianA'], $f['a']);
        expect($props['conferences'][0]['booked']['teacher'])->toBe($f['teacher']->name);
    });
});

it('takes a typed signature with the time and IP, and refuses a second answer or a stranger', function () {
    $f = fwFixture();
    $form = inSchool($f['school'], fn () => FamilyWorkflows::createConsent([
        'title' => 'Photo permission', 'body_en' => 'May we take photos?', 'audience_type' => 'school', 'audience_ids' => [],
    ], $f['registrar']));
    expect(inSchool($f['school'], fn () => ConsentResponse::where('form_id', $form->id)->count()))->toBe(2);
    $response = inSchool($f['school'], fn () => ConsentResponse::where('form_id', $form->id)->where('student_id', $f['a']->id)->firstOrFail());

    $this->actingAs($f['guardianB'], 'parent')->post("/parent/sis/consents/{$response->id}/answer", ['decision' => 'signed', 'typed_name' => 'Bana', 'accept' => 1])
        ->assertForbidden();
    $this->actingAs($f['guardianA'], 'parent')->post("/parent/sis/consents/{$response->id}/answer", ['decision' => 'signed', 'typed_name' => 'A', 'accept' => 1])
        ->assertSessionHasErrors('typed_name');
    $this->actingAs($f['guardianA'], 'parent')->post("/parent/sis/consents/{$response->id}/answer", ['decision' => 'signed', 'typed_name' => 'Ali Ahmed', 'accept' => 1])
        ->assertSessionHas('success');
    $this->actingAs($f['guardianA'], 'parent')->post("/parent/sis/consents/{$response->id}/answer", ['decision' => 'declined'])
        ->assertSessionHasErrors('typed_name');

    inSchool($f['school'], function () use ($response, $f) {
        $signed = ConsentResponse::find($response->id);
        expect($signed->status)->toBe('signed')->and($signed->signed_name)->toBe('Ali Ahmed')
            ->and($signed->signed_at)->not->toBeNull()->and($signed->signed_ip)->not->toBeNull()->and($signed->guardian_id)->toBe($f['guardianA']->id);
    });
});

it('chases pending consents once every three days, not on every press', function () {
    $f = fwFixture();
    $form = inSchool($f['school'], fn () => FamilyWorkflows::createConsent([
        'title' => 'Trip', 'body_en' => 'Trip on Monday.', 'audience_type' => 'school', 'audience_ids' => [],
    ], $f['registrar']));

    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->post("/sis/family-workflows/consents/{$form->id}/chase")->assertRedirect();
    inSchool($f['school'], fn () => expect(NoticeDelivery::where('kind', 'consent')->count())->toBe(4)); // 2 on creation, 2 chased

    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->post("/sis/family-workflows/consents/{$form->id}/chase")->assertRedirect();
    inSchool($f['school'], fn () => expect(NoticeDelivery::where('kind', 'consent')->count())->toBe(4));
});

it('issues bilingual letters, serves them as PDF to the right family only', function () {
    $f = fwFixture();
    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->post('/sis/family-workflows/letters', [
        'title' => 'Welcome letter', 'body_en' => 'Welcome to the school.', 'body_ar' => 'أهلاً بكم في المدرسة.',
        'audience_type' => 'section', 'audience_ids' => [$f['sectionOne']->id], 'issued_on' => FW_EVENT_DAY,
    ])->assertSessionHas('success');

    $letter = inSchool($f['school'], fn () => SchoolLetter::firstOrFail());
    expect(inSchool($f['school'], fn () => SchoolLetter::count()))->toBe(1);

    $response = $this->actingAs($f['guardianA'], 'parent')->get("/parent/sis/letters/{$letter->id}/pdf");
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf');

    $this->actingAs($f['guardianB'], 'parent')->get("/parent/sis/letters/{$letter->id}/pdf")->assertNotFound();
});

it('lets the school request a file and a family upload it, and refuses another family', function () {
    Storage::fake('local');
    $f = fwFixture();
    $this->actingAs($f['registrar'], 'web')->withSession(['school_id' => $f['school']->id])->post('/sis/family-workflows/documents', [
        'title' => 'Passport copy', 'audience_type' => 'section', 'audience_ids' => [$f['sectionOne']->id], 'due_on' => FW_EVENT_DAY,
    ])->assertSessionHas('success');

    $request = inSchool($f['school'], fn () => DocumentRequest::firstOrFail());
    expect($request->student_id)->toBe($f['a']->id)->and($request->status)->toBe('requested');

    $file = UploadedFile::fake()->create('passport.pdf', 20, 'application/pdf');
    $this->actingAs($f['guardianB'], 'parent')->post("/parent/sis/document-requests/{$request->id}/upload", ['file' => $file])->assertForbidden();
    $this->actingAs($f['guardianA'], 'parent')->post("/parent/sis/document-requests/{$request->id}/upload", ['file' => $file])->assertSessionHas('success');

    inSchool($f['school'], function () use ($request) {
        $fresh = DocumentRequest::find($request->id);
        expect($fresh->status)->toBe('uploaded')->and($fresh->file_name)->toBe('passport.pdf')->and($fresh->file_path)->not->toBeNull();
        Storage::disk('local')->assertExists($fresh->file_path);
    });
});

it('sends a conference reminder the day before, once', function () {
    $f = fwFixture();
    $event = fwEvent($f);
    inSchool($f['school'], fn () => FamilyWorkflows::book($event->slots()->orderBy('id')->firstOrFail(), $f['a'], $f['guardianA']));

    Carbon::setTestNow(Carbon::parse('2026-12-21 09:00', 'Asia/Dubai'));
    try {
        $this->artisan('sis:family-reminders')->assertSuccessful();
        $this->artisan('sis:family-reminders')->assertSuccessful();
    } finally {
        Carbon::setTestNow();
    }

    inSchool($f['school'], fn () => expect(NoticeDelivery::where('dedupe_key', 'like', 'conference:%:reminder')->count())->toBe(1));
});
