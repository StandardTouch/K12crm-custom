<?php

use App\Models\Activity;
use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Models\InquiryMerge;
use App\Models\Task;
use App\Support\Tenant;
use Carbon\Carbon;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->bravo = makeSchool('bravo');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->officer = staffIn($this->alpha, 'Admissions officer');
    $this->session = ['school_id' => $this->alpha->id];
});

afterEach(fn () => Carbon::setTestNow());

/** A lead written straight to the table, so two leads can share a phone for the test. */
function rawLead($school, array $attrs): Inquiry
{
    return inSchoolLead($school, fn () => Inquiry::create(array_merge([
        'ref_no' => 'INQ-T-'.uniqid(), 'parent_name' => 'Parent', 'child_name' => 'Child', 'source' => 'website',
        'language' => 'en', 'status' => 'New', 'score' => 10, 'campus_id' => Campus::first()?->id,
    ], $attrs)));
}

function inSchoolLead($school, callable $fn)
{
    $previous = Tenant::school();
    Tenant::set($school);
    try {
        return $fn();
    } finally {
        Tenant::set($previous);
    }
}

it('lists leads that share a phone number, once per pair', function () {
    inSchoolLead($this->alpha, function () {
        rawLead($this->alpha, ['phone' => '0501111111']);
        rawLead($this->alpha, ['phone' => '0501111111']);
    });
    Tenant::set($this->alpha);
    expect(\App\Services\DuplicateMerge::pairs())->toHaveCount(1);
    Tenant::clear();
});

it('merges a duplicate into the winner, moves its history, and fills the winner\'s blanks', function () {
    Tenant::set($this->alpha);
    $winner = rawLead($this->alpha, ['phone' => '0502222222', 'email' => null]);
    $dup = rawLead($this->alpha, ['phone' => '0502222222', 'email' => 'dup@example.test']);
    Activity::create(['school_id' => $this->alpha->id, 'subject_type' => $dup->getMorphClass(), 'subject_id' => $dup->id, 'type' => 'call', 'body' => 'Called']);
    Task::create(['school_id' => $this->alpha->id, 'subject_type' => $dup->getMorphClass(), 'subject_id' => $dup->id, 'title' => 'Call back']);
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/inquiries/merge', ['winner_id' => $winner->id, 'loser_id' => $dup->id])->assertRedirect();

    Tenant::set($this->alpha);
    expect(Inquiry::find($winner->id)->email)->toBe('dup@example.test');
    expect(Inquiry::find($dup->id)->merged_into_id)->toBe($winner->id)->and(Inquiry::find($dup->id)->status)->toBe('Closed');
    expect(Activity::where('subject_id', $winner->id)->where('body', 'Called')->exists())->toBeTrue();
    expect(Task::where('subject_id', $winner->id)->where('title', 'Call back')->exists())->toBeTrue();
    expect(Task::where('subject_id', $dup->id)->count())->toBe(0);
    expect(InquiryMerge::count())->toBe(1);
    Tenant::clear();
});

it('hides a merged duplicate from the inquiry list', function () {
    Tenant::set($this->alpha);
    $winner = rawLead($this->alpha, ['child_name' => 'Winner kid']);
    $dup = rawLead($this->alpha, ['child_name' => 'Duplicate kid']);
    Tenant::clear();
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/inquiries/merge', ['winner_id' => $winner->id, 'loser_id' => $dup->id]);

    $this->actingAs($this->admin)->withSession($this->session)->get('/inquiries')->assertOk()
        ->assertDontSee('Duplicate kid')->assertSee('Winner kid');
});

it('undoes a merge within 7 days, and not after', function () {
    Tenant::set($this->alpha);
    $winner = rawLead($this->alpha, ['email' => null]);
    $dup = rawLead($this->alpha, ['email' => 'x@example.test', 'status' => 'Contacted']);
    Activity::create(['school_id' => $this->alpha->id, 'subject_type' => $dup->getMorphClass(), 'subject_id' => $dup->id, 'type' => 'call', 'body' => 'Moved']);
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/inquiries/merge', ['winner_id' => $winner->id, 'loser_id' => $dup->id]);

    Tenant::set($this->alpha);
    $merge = InquiryMerge::first();
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)->post("/inquiries/merges/{$merge->id}/undo")->assertRedirect();

    Tenant::set($this->alpha);
    expect(Inquiry::find($dup->id)->merged_into_id)->toBeNull()->and(Inquiry::find($dup->id)->status)->toBe('Contacted');
    expect(Inquiry::find($winner->id)->email)->toBeNull();
    expect(Activity::where('subject_id', $dup->id)->where('body', 'Moved')->exists())->toBeTrue();
    Tenant::clear();

    // A second undo is refused.
    $this->actingAs($this->admin)->withSession($this->session)->post("/inquiries/merges/{$merge->id}/undo")->assertStatus(422);
});

it('refuses an undo after the 7-day window', function () {
    Tenant::set($this->alpha);
    $winner = rawLead($this->alpha, []);
    $dup = rawLead($this->alpha, []);
    $merge = \App\Services\DuplicateMerge::merge($winner, $dup, [], null);
    Carbon::setTestNow(now()->addDays(8));

    expect(fn () => \App\Services\DuplicateMerge::undo($merge->fresh(), null))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(Inquiry::find($dup->id)->merged_into_id)->toBe($winner->id);
    Tenant::clear();
});

it('will not merge a duplicate that already has an application', function () {
    Tenant::set($this->alpha);
    $winner = rawLead($this->alpha, []);
    $dup = rawLead($this->alpha, []);
    [$family, , $student] = familyIn($this->alpha, 'Dup');
    Application::create([
        'ref_no' => 'APP-DUP', 'student_id' => $student->id, 'family_id' => $family->id, 'inquiry_id' => $dup->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Application Started',
    ]);
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/inquiries/merge', ['winner_id' => $winner->id, 'loser_id' => $dup->id])->assertStatus(422);
});

it('lets only people with inquiries.merge merge, and keeps leads inside their school', function () {
    Tenant::set($this->alpha);
    $winner = rawLead($this->alpha, []);
    $dup = rawLead($this->alpha, []);
    Tenant::clear();

    $this->actingAs($this->officer)->withSession($this->session)
        ->post('/inquiries/merge', ['winner_id' => $winner->id, 'loser_id' => $dup->id])->assertForbidden();

    $foreign = inSchoolLead($this->bravo, fn () => rawLead($this->bravo, []));
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/inquiries/merge', ['winner_id' => $winner->id, 'loser_id' => $foreign->id])->assertNotFound();
});
