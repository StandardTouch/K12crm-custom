<?php

use App\Models\Alumnus;
use App\Models\Family;
use App\Models\Guardian;
use App\Services\ReturningFamily;
use App\Support\Tenant;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->session = ['school_id' => $this->alpha->id];
});

it('recognises a family with children at the school by phone', function () {
    Tenant::set($this->alpha);
    [$family, , $student] = familyIn($this->alpha, 'Return');
    $family->update(['primary_phone' => '0509990001']);
    $lead = inquiryIn($this->alpha, ['phone' => '0509990001', 'parent_name' => 'New name']);

    $match = ReturningFamily::for($lead->fresh());
    expect($match)->not->toBeNull();
    expect($match['enrolled_children'])->toBeGreaterThanOrEqual(1);
    expect($match['children'])->toContain($student->fullName());
    Tenant::clear();
});

it('recognises an alumnus by email', function () {
    Tenant::set($this->alpha);
    Alumnus::create(['school_id' => $this->alpha->id, 'name' => 'Old Student', 'contact_email' => 'former@example.test']);
    $lead = inquiryIn($this->alpha, ['email' => 'former@example.test']);

    $match = ReturningFamily::for($lead->fresh());
    expect($match['alumni'])->toContain('Old Student');
    Tenant::clear();
});

it('does not call a new family returning', function () {
    Tenant::set($this->alpha);
    $lead = inquiryIn($this->alpha, ['phone' => '0508880001', 'email' => 'brandnew@example.test']);
    expect(ReturningFamily::for($lead->fresh()))->toBeNull();
    Tenant::clear();
});

it('does not match a family that only made an inquiry before', function () {
    Tenant::set($this->alpha);
    $earlier = inquiryIn($this->alpha, ['phone' => '0507770001']);
    $lead = inquiryIn($this->alpha, ['phone' => '0507770001', 'child_name' => 'Another']);
    // The second lead is linked to the same family, which has no children or alumni yet.
    expect(ReturningFamily::for($lead->fresh()))->toBeNull();
    Tenant::clear();
});

it('never matches another school\'s families', function () {
    Tenant::set($this->bravo);
    [$family] = familyIn($this->bravo, 'Other');
    $family->update(['primary_phone' => '0506660001']);
    Tenant::clear();

    Tenant::set($this->alpha);
    $lead = inquiryIn($this->alpha, ['phone' => '0506660001']);
    expect(ReturningFamily::for($lead->fresh()))->toBeNull();
    Tenant::clear();
});

it('shows the returning banner on the inquiry', function () {
    Tenant::set($this->alpha);
    [$family] = familyIn($this->alpha, 'Banner');
    $family->update(['primary_phone' => '0505550001']);
    $lead = inquiryIn($this->alpha, ['phone' => '0505550001']);
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)->get("/inquiries/{$lead->id}")
        ->assertOk()->assertSee('Child Banner', false);
});
