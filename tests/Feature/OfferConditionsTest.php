<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Offer;
use App\Models\OfferCondition;
use App\Services\OfferConditions;
use App\Services\Pipeline;
use App\Support\Tenant;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->school = makeSchool('conditions');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    [$this->family, $this->guardian, $student] = familyIn($this->school, 'Cond');
    $this->application = Application::create([
        'ref_no' => 'APP-C-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Registration Pending',
    ]);
    $this->offer = Offer::create(['application_id' => $this->application->id, 'status' => 'Accepted', 'body_en' => 'Offer text', 'body_ar' => 'نص']);
    $this->condition = OfferConditions::add($this->offer, 'Original birth certificate', 'شهادة الميلاد الأصلية', null, null);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

it('blocks enrolment while a condition is open, and names the condition', function () {
    $app = inSchool($this->school, fn () => Application::find($this->application->id));

    expect(fn () => inSchool($this->school, fn () => Pipeline::move($app, 'Enrolled', null, null, true)))
        ->toThrow(ValidationException::class, 'Original birth certificate');
    expect(inSchool($this->school, fn () => Application::find($this->application->id)->stage))->toBe('Registration Pending');
});

it('allows enrolment once the condition is marked met', function () {
    inSchool($this->school, fn () => OfferConditions::markMet(OfferCondition::find($this->condition->id), null));
    $app = inSchool($this->school, fn () => Application::find($this->application->id));

    inSchool($this->school, fn () => Pipeline::move($app, 'Enrolled', null, null, true));
    expect(inSchool($this->school, fn () => Application::find($this->application->id)->stage))->toBe('Enrolled');
});

it('waives a condition only with a reason, and only for users who can approve offers', function () {
    $this->actingAs($this->officer)->withSession($this->session)
        ->post('/offer-conditions/'.$this->condition->id.'/waive', ['reason' => 'Seen in person'])->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/offer-conditions/'.$this->condition->id.'/waive', ['reason' => 'x'])->assertSessionHasErrors('reason');

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/offer-conditions/'.$this->condition->id.'/waive', ['reason' => 'Seen the original in the office'])->assertRedirect();

    $app = inSchool($this->school, fn () => Application::find($this->application->id));
    inSchool($this->school, fn () => Pipeline::move($app, 'Enrolled', null, null, true));
    expect(inSchool($this->school, fn () => OfferCondition::find($this->condition->id)->override_reason))->toBe('Seen the original in the office');
});

it('lists the conditions on the offer letter and on the parent dashboard', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->get('/offers/'.$this->offer->id.'/letter')->assertOk()->assertSee('Original birth certificate', false);

    $this->actingAs($this->guardian, 'parent')->withSession($this->session)->get('/parent')
        ->assertInertia(fn ($page) => $page->where('children.0.applications.0.offers.0.conditions.0', 'Original birth certificate'));
});

it('lets a user with applications.edit add a condition, but not one without offers.create', function () {
    $this->actingAs($this->officer)->withSession($this->session)
        ->post('/offers/'.$this->offer->id.'/conditions', ['text_en' => 'Medical form'])->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/offers/'.$this->offer->id.'/conditions', ['text_en' => 'Medical form'])->assertRedirect();
    expect(inSchool($this->school, fn () => OfferCondition::where('text_en', 'Medical form')->exists()))->toBeTrue();
});
