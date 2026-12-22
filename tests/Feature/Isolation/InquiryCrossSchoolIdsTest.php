<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Models\MarketingCampaign;
use App\Models\Review;
use App\Models\SeatCapacity;
use App\Models\Appointment;
use App\Models\Rubric;
use App\Services\Inquiries;

beforeEach(function () {
    $this->a = makeSchool('inq-iso-a');
    $this->b = makeSchool('inq-iso-b');
    $this->admin = staffIn($this->a, 'School administrator', 'admin@inq-iso-a.test');
    $this->manager = staffIn($this->a, 'Admissions manager', 'manager@inq-iso-a.test');
    $this->bStaff = staffIn($this->b, 'Admissions officer', 'officer@inq-iso-b.test');
    $this->bStaff->update(['name' => 'Bravo Staff']);
    $this->session = ['school_id' => $this->a->id];

    $this->bCampus = inSchool($this->b, fn () => Campus::query()->value('id'));
    $this->bGrade = inSchool($this->b, fn () => Grade::query()->value('id'));
    $this->aCampus = inSchool($this->a, fn () => Campus::query()->value('id'));
    $this->aGrade = inSchool($this->a, fn () => Grade::query()->value('id'));

    $this->aInquiry = inquiryIn($this->a, ['child_name' => 'Alpha Child']);
    [$family, $guardian, $student] = familyIn($this->a, 'Alpha');
    $this->aFamily = $family;
    $this->aGuardian = $guardian;
    $this->aStudent = $student;
    $this->aApp = inSchool($this->a, fn () => Application::create([
        'ref_no' => 'APP-INQ-A', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => $this->aCampus, 'grade_id' => $this->aGrade, 'academic_year' => '2027', 'stage' => 'Application Started',
    ]));
});

it('refuses another school\'s campus and grade on an inquiry store', function () {
    $this->actingAs($this->manager)->withSession($this->session)
        ->post('/inquiries', ['parent_name' => 'Ali', 'child_name' => 'Sara', 'phone' => '0500000101', 'campus_id' => $this->bCampus, 'grade_id' => $this->bGrade])
        ->assertSessionHasErrors(['campus_id', 'grade_id']);

    expect(Inquiry::withoutGlobalScopes()->where('school_id', $this->a->id)->where('phone', '0500000101')->exists())->toBeFalse();
});

it('refuses another school\'s user as an inquiry assignee', function () {
    $this->actingAs($this->manager)->withSession($this->session)
        ->post('/inquiries/'.$this->aInquiry->id.'/assign', ['assignee_id' => $this->bStaff->id])
        ->assertSessionHasErrors('assignee_id');

    expect(inSchool($this->a, fn () => Inquiry::find($this->aInquiry->id)->assignee_id))->not->toBe($this->bStaff->id);
});

it('refuses another school\'s grade and campus when converting an inquiry', function () {
    $this->actingAs($this->manager)->withSession($this->session)
        ->post('/inquiries/'.$this->aInquiry->id.'/convert', ['grade_id' => $this->bGrade, 'campus_id' => $this->bCampus])
        ->assertSessionHasErrors(['grade_id', 'campus_id']);

    expect(Application::withoutGlobalScopes()->where('school_id', $this->a->id)->where('grade_id', $this->bGrade)->exists())->toBeFalse();
});

it('refuses another school\'s user as an application assignee', function () {
    $this->actingAs($this->manager)->withSession($this->session)
        ->post('/applications/'.$this->aApp->id.'/assign', ['assignee_id' => $this->bStaff->id])
        ->assertSessionHasErrors('assignee_id');

    expect(inSchool($this->a, fn () => Application::find($this->aApp->id)->assignee_id))->toBeNull();
});

it('refuses another school\'s user as an application reviewer and writes no review row', function () {
    $this->actingAs($this->manager)->withSession($this->session)
        ->post('/applications/'.$this->aApp->id.'/reviewers', ['reviewer_ids' => [$this->bStaff->id]])
        ->assertSessionHasErrors('reviewer_ids.0');

    expect(Review::withoutGlobalScopes()->where('application_id', $this->aApp->id)->count())->toBe(0);
});

it('refuses another school\'s campus, assignee and application on a calendar appointment', function () {
    $this->actingAs($this->manager)->withSession($this->session)
        ->post('/calendar', [
            'type' => 'tour', 'starts_at' => now()->addDays(2)->toDateTimeString(), 'duration_minutes' => 30,
            'campus_id' => $this->bCampus, 'assignee_id' => $this->bStaff->id, 'application_id' => $this->aApp->id + 999,
        ])
        ->assertSessionHasErrors(['campus_id', 'assignee_id', 'application_id']);

    expect(Appointment::withoutGlobalScopes()->where('school_id', $this->a->id)->count())->toBe(0);
});

it('refuses another school\'s campus and grade for seat capacity', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/seats/capacity', ['campus_id' => $this->bCampus, 'grade_id' => $this->bGrade, 'academic_year' => 2027, 'max_seats' => 20])
        ->assertSessionHasErrors(['campus_id', 'grade_id']);

    expect(SeatCapacity::withoutGlobalScopes()->where('school_id', $this->a->id)->count())->toBe(0);
});

it('refuses another school\'s grade on a rubric', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/rubrics', ['grade_id' => $this->bGrade, 'name' => 'Cross rubric'])
        ->assertSessionHasErrors('grade_id');

    expect(Rubric::withoutGlobalScopes()->where('school_id', $this->a->id)->count())->toBe(0);
});

it('refuses another school\'s campus on the public apply form', function () {
    $before = Inquiry::withoutGlobalScopes()->where('school_id', $this->a->id)->count();

    $this->post('/s/inq-iso-a/apply', [
        'parent_name' => 'Ali', 'child_name' => 'Sara', 'phone' => '0500000102', 'campus_id' => $this->bCampus, 'consent' => '1',
    ])->assertSessionHasErrors('campus_id');

    expect(Inquiry::withoutGlobalScopes()->where('school_id', $this->a->id)->count())->toBe($before);
});

it('refuses another school\'s grade on the kiosk form with a 422', function () {
    inSchool($this->a, fn () => MarketingCampaign::create([
        'name' => 'Alpha Fair', 'type' => 'event', 'event_code' => 'alpha-fair', 'channel' => 'walk-in', 'spend_minor' => 0,
    ]));

    $this->postJson('/s/inq-iso-a/event/alpha-fair', [
        'client_ref' => 'kiosk-iso-1', 'parent_name' => 'Ali', 'child_name' => 'Sara', 'phone' => '0500000103',
        'grade_id' => $this->bGrade, 'consent' => true,
    ])->assertStatus(422);

    expect(Inquiry::withoutGlobalScopes()->where('school_id', $this->a->id)->where('phone', '0500000103')->exists())->toBeFalse();
});

it('refuses another school\'s grade on a parent draft application', function () {
    $this->actingAs($this->aGuardian, 'parent')->withSession($this->session)
        ->post('/parent/children/'.$this->aStudent->id.'/draft', ['grade_id' => $this->bGrade, 'campus_id' => $this->aCampus])
        ->assertSessionHasErrors('grade_id');
});

it('drops a foreign campus and grade in Inquiries::create and keeps the own school default campus', function () {
    $result = inSchool($this->a, fn () => Inquiries::create([
        'parent_name' => 'Ali', 'child_name' => 'Sara', 'phone' => '0500000104',
        'campus_id' => $this->bCampus, 'grade_id' => $this->bGrade,
    ], 'web'));

    expect($result['inquiry']->grade_id)->toBeNull()
        ->and($result['inquiry']->campus_id)->toBe($this->aCampus);
});
