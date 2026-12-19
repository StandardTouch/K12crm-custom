<?php

use App\Models\Application;
use App\Models\ApplicationForm;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\SensitiveAccessLog;
use App\Support\Tenant;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->session = ['school_id' => $this->alpha->id];
    $this->target = appWithSensitiveForm($this->alpha, 'APP-S1', ['national_id' => 'A1234567', 'child_name' => 'Sara']);
});

function appWithSensitiveForm($school, string $ref, array $answers): Application
{
    Tenant::set($school);
    [$family, , $student] = familyIn($school, 'Sens');
    ApplicationForm::create([
        'school_id' => $school->id, 'name' => 'Parent form', 'audience' => 'parent', 'status' => 'published', 'version' => 1,
        'schema' => ['steps' => [['id' => 's1', 'title' => 'Child', 'fields' => [
            ['key' => 'national_id', 'label' => 'National ID', 'type' => 'text', 'sensitive' => true],
            ['key' => 'child_name', 'label' => 'Child name', 'type' => 'text'],
        ]]]],
    ]);
    $application = Application::create([
        'ref_no' => $ref, 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027,
        'stage' => 'Application Started', 'answers' => $answers,
    ]);
    Tenant::clear();

    return $application;
}

it('reveals a sensitive answer to someone with the permission, and logs it', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post("/applications/{$this->target->id}/sensitive/national_id")
        ->assertOk()->assertJson(['value' => 'A1234567']);

    Tenant::set($this->alpha);
    $log = SensitiveAccessLog::latest('id')->first();
    expect($log->field)->toBe('national_id')->and($log->user_id)->not->toBeNull()->and($log->subject_id)->toBe($this->target->id)->and($log->subject_type)->toBe('application');
    Tenant::clear();
});

it('refuses the reveal without the permission and logs nothing', function () {
    $this->actingAs($this->officer)->withSession($this->session)
        ->post("/applications/{$this->target->id}/sensitive/national_id")->assertForbidden();

    Tenant::set($this->alpha);
    expect(SensitiveAccessLog::count())->toBe(0);
    Tenant::clear();
});

it('only reveals fields the form marks as sensitive', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post("/applications/{$this->target->id}/sensitive/child_name")->assertNotFound();
});

it('keeps one school\'s sensitive answers away from another school', function () {
    $other = appWithSensitiveForm($this->bravo, 'APP-B1', ['national_id' => 'B999']);
    $this->actingAs($this->admin)->withSession($this->session)
        ->post("/applications/{$other->id}/sensitive/national_id")->assertNotFound();
});

it('shows the access log to the administrator and not to an officer', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post("/applications/{$this->target->id}/sensitive/national_id");

    $this->actingAs($this->admin)->withSession($this->session)->get('/security/access-log')->assertOk();
    $this->actingAs($this->officer)->withSession($this->session)->get('/security/access-log')->assertForbidden();
});

it('does not show the value on the application page until someone asks', function () {
    $html = $this->actingAs($this->admin)->withSession($this->session)
        ->get("/applications/{$this->target->id}")->assertOk()->getContent();
    expect($html)->not->toContain('A1234567');
});
