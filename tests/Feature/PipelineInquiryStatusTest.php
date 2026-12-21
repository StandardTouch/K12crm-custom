<?php

use App\Models\Campus;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('pipeline-status');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->session = ['school_id' => $this->school->id];
});

function makeInquiry($school, string $status, string $ref): Inquiry
{
    return inSchool($school, function () use ($school, $status, $ref) {
        $campus = Campus::create(['name' => 'Main '.$ref, 'address' => 'Dubai', 'is_demo' => false]);
        $grade = Grade::create(['name' => 'G '.$ref, 'sort_order' => 1, 'min_age' => 4, 'max_age' => 5]);

        return Inquiry::create([
            'ref_no' => $ref, 'family_id' => null, 'campus_id' => $campus->id, 'grade_id' => $grade->id,
            'parent_name' => 'Parent '.$ref, 'child_name' => 'Child '.$ref, 'phone' => '0500000002',
            'language' => 'en', 'source' => 'web', 'status' => $status, 'score' => 0,
        ]);
    });
}

it('puts an inquiry in the column that matches its status', function () {
    $contacted = makeInquiry($this->school, 'Contacted', 'INQ-S-1');

    $this->actingAs($this->admin)->withSession($this->session)->get('/pipeline')->assertInertia(fn ($page) => $page
        ->component('Admissions/Pipeline', false)
        ->where('columns', fn ($columns) => collect(collect($columns)->firstWhere('stage', 'Contacted')['cards'])
            ->contains(fn ($c) => ($c['kind'] ?? null) === 'inquiry' && $c['id'] === $contacted->id))
        ->where('columns', fn ($columns) => ! collect(collect($columns)->firstWhere('stage', 'New Inquiry')['cards'])
            ->contains(fn ($c) => ($c['id'] ?? null) === $contacted->id)));
});

it('changes the inquiry status when its card is dropped in another column', function () {
    $inquiry = makeInquiry($this->school, 'New', 'INQ-S-2');

    $this->actingAs($this->admin)->withSession($this->session)
        ->post("/inquiries/{$inquiry->id}/stage", ['stage' => 'School Visit Booked'])
        ->assertRedirect();

    expect(inSchool($this->school, fn () => Inquiry::find($inquiry->id)->status))->toBe('Tour Booked');
});

it('refuses a column that cannot hold an inquiry', function () {
    $inquiry = makeInquiry($this->school, 'New', 'INQ-S-3');

    $this->actingAs($this->admin)->withSession($this->session)
        ->post("/inquiries/{$inquiry->id}/stage", ['stage' => 'Under Review'])
        ->assertSessionHasErrors('stage');

    expect(inSchool($this->school, fn () => Inquiry::find($inquiry->id)->status))->toBe('New');
});

it('shows a lost inquiry under Rejected and a waitlisted one under Waitlisted', function () {
    $lost = makeInquiry($this->school, 'Lost', 'INQ-S-4');
    $waitlisted = makeInquiry($this->school, 'Waitlisted', 'INQ-S-5');

    $this->actingAs($this->admin)->withSession($this->session)->get('/pipeline')->assertInertia(fn ($page) => $page
        ->component('Admissions/Pipeline', false)
        ->where('ended', fn ($ended) => collect($ended)->contains(fn ($c) => ($c['kind'] ?? null) === 'inquiry' && $c['id'] === $lost->id && $c['stage'] === 'Rejected')
            && collect($ended)->contains(fn ($c) => ($c['kind'] ?? null) === 'inquiry' && $c['id'] === $waitlisted->id && $c['stage'] === 'Waitlisted')));
});
