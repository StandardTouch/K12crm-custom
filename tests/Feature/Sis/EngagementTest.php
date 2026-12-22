<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\DigitalId;
use App\Models\Sis\Enrollment;
use App\Models\Sis\JournalEntry;
use App\Models\Sis\House;
use App\Models\Sis\PortfolioItem;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\StudentAccount;
use App\Models\Student;
use App\Services\Sis\Achievements;
use App\Services\Sis\DigitalIds;
use App\Services\Sis\Houses;
use App\Services\Sis\Journal;
use App\Services\Sis\Portfolio;
use App\Services\Sis\Slots\Slots;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

/** A school with two students (A in the teacher's section, B in another), a teacher, a head of department and a registrar. */
function s6Fixture(): array
{
    $school = s1School('engage', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $sectionOne = s1Section($school, $year, 'A', $campus);
    $sectionTwo = s1Section($school, $year, 'B', $campus);
    $teacher = staffIn($school, 'Teacher', 'teacher-s6@'.$school->slug.'.test');
    $head = staffIn($school, 'Head of department', 'head-s6@'.$school->slug.'.test');
    $registrar = staffIn($school, 'Registrar', 'registrar-s6@'.$school->slug.'.test');
    $since = Carbon::today()->subMonth()->toDateString();
    [$familyA, $guardian] = s1Family($school, 'Rahal', '0501234567');
    [$familyB] = s1Family($school, 'Other', '0522222222');
    $a = s1Child($school, $familyA, 'Reem', 'Rahal');
    $b = s1Child($school, $familyB, 'Bassam', 'Other');
    inSchool($school, function () use ($teacher, $head, $sectionOne, $sectionTwo, $since, $a, $b) {
        StaffAssignment::create(['user_id' => $teacher->id, 'section_id' => $sectionOne->id, 'role' => 'teacher', 'starts_on' => $since]);
        StaffAssignment::create(['user_id' => $head->id, 'section_id' => $sectionOne->id, 'role' => 'teacher', 'starts_on' => $since]);
        foreach ([[$a, $sectionOne], [$b, $sectionTwo]] as [$student, $section]) {
            $enrollment = Enrollment::create(['student_id' => $student->id, 'academic_year_id' => $section->academic_year_id,
                'campus_id' => $section->campus_id, 'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => $since, 'source' => 'direct']);
            SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => $since]);
        }
    });

    return compact('school', 'teacher', 'head', 'registrar', 'a', 'b', 'guardian');
}

function s6Get(array $fx, $who, string $path)
{
    return test()->actingAs($who)->withSession(['school_id' => $fx['school']->id])->get($path);
}

it('approves a journal entry with a second person, and never lets the author approve it', function () {
    $fx = s6Fixture();
    $this->actingAs($fx['teacher'])->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/engagement/journal', ['student_id' => $fx['a']->id, 'observed_on' => '2026-12-10', 'milestone' => 'Counts to ten', 'observation' => 'Counted ten blocks unaided.'])
        ->assertRedirect();

    $entry = inSchool($fx['school'], fn () => JournalEntry::where('student_id', $fx['a']->id)->firstOrFail());
    expect($entry->status)->toBe('draft');

    // Parents do not see it yet.
    expect(inSchool($fx['school'], fn () => Journal::forParents($fx['a'])->count()))->toBe(0);

    // The author cannot approve it, the head can.
    $this->actingAs($fx['teacher'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/engagement/journal/{$entry->id}/approve")->assertStatus(403);
    $this->actingAs($fx['head'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/engagement/journal/{$entry->id}/approve")->assertStatus(302);
    expect($entry->fresh()->status)->toBe('approved');

    // Now the guardian sees it on the child page, in the journal section.
    $this->actingAs($fx['guardian'], 'parent')->get('/parent/sis/children/'.$fx['a']->id)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('sections', fn ($sections) => collect($sections)->pluck('key')->contains('journal')));
});

it('stops a teacher writing about a student outside their classes', function () {
    $fx = s6Fixture();
    $this->actingAs($fx['teacher'])->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/engagement/journal', ['student_id' => $fx['b']->id, 'observed_on' => '2026-12-10', 'observation' => 'Not my class.'])
        ->assertStatus(404);
});

it('counts house points in the running competition and refuses a zero or too large award', function () {
    $fx = s6Fixture();
    $registrar = $fx['registrar'];
    $this->actingAs($registrar)->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/engagement/houses', ['name' => 'Falcons', 'color' => '#ff0000'])->assertRedirect();
    $this->actingAs($registrar)->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/engagement/competitions', ['name' => 'Autumn', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31'])->assertRedirect();

    $house = inSchool($fx['school'], fn () => House::where('name', 'Falcons')->firstOrFail());
    $this->actingAs($registrar)->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/engagement/houses/assign", ['student_id' => $fx['a']->id, 'house_id' => $house->id])->assertRedirect();

    $teacher = $fx['teacher'];
    $this->actingAs($teacher)->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/engagement/houses/{$house->id}/points", ['points' => 5, 'reason' => 'Helped a friend', 'student_id' => $fx['a']->id])->assertRedirect();
    $this->actingAs($teacher)->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/engagement/houses/{$house->id}/points", ['points' => 0, 'reason' => 'Nothing'])->assertSessionHasErrors('points');
    $this->actingAs($teacher)->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/engagement/houses/{$house->id}/points", ['points' => 500, 'reason' => 'Too many'])->assertSessionHasErrors('points');

    inSchool($fx['school'], function () use ($house) {
        $board = Houses::leaderboard();
        expect($board['competition'])->toBe('Autumn');
        expect(collect($board['rows'])->firstWhere('id', $house->id)['points'])->toBe(5);
    });
});

it('issues a digital ID, reissues it as a new version that revokes the old one, and verifies both', function () {
    $fx = s6Fixture();
    $registrar = $fx['registrar'];
    $this->actingAs($registrar)->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/engagement/ids', ['holder_type' => 'student', 'holder_id' => $fx['a']->id])->assertRedirect();
    $this->actingAs($registrar)->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/engagement/ids', ['holder_type' => 'student', 'holder_id' => $fx['a']->id])->assertRedirect();

    [$old, $new] = inSchool($fx['school'], fn () => DigitalId::where('holder_id', $fx['a']->id)->orderBy('version')->get()->all());
    expect($old->version)->toBe(1)->and($old->status)->toBe('revoked')
        ->and($new->version)->toBe(2)->and($new->status)->toBe('active');

    // Verification is public: valid card, revoked card, and a made-up token.
    $validUrl = inSchool($fx['school'], fn () => DigitalIds::verifyUrl($new));
    $oldUrl = inSchool($fx['school'], fn () => DigitalIds::verifyUrl($old));
    $this->get($validUrl)->assertOk()->assertSee(__('sis_engagement.verify_valid'));
    $this->get($oldUrl)->assertOk()->assertSee(__('sis_engagement.verify_revoked'));
    $this->get('/student/verify/'.str_repeat('x', 40).'?school='.$fx['school']->slug.'&s=nope')->assertOk()->assertSee(__('sis_engagement.verify_unknown'));
    $this->get(str_replace('&s=', '&s=00', $validUrl))->assertOk()->assertSee(__('sis_engagement.verify_unknown'));

    // The printable card is for staff who may see the student.
    $this->actingAs($registrar)->withSession(['school_id' => $fx['school']->id])
        ->get("/sis/engagement/ids/{$new->id}/card")->assertOk()->assertSee('Reem');
});

it('lets a student add a portfolio item from the portal', function () {
    $fx = s6Fixture();
    $username = inSchool($fx['school'], fn () => $fx['a']->student_no ?: 'S'.$fx['a']->id);
    $account = inSchool($fx['school'], fn () => StudentAccount::create([
        'school_id' => $fx['school']->id, 'student_id' => $fx['a']->id, 'username' => $username,
        'password' => Hash::make('demo1234'), 'enabled' => true,
    ]));

    $this->actingAs($account, 'student')->withSession(['school_id' => $fx['school']->id])
        ->post('/student/portfolio', ['title' => 'My painting', 'reflection' => 'I used blue.'])->assertRedirect('/student');
    $item = inSchool($fx['school'], fn () => PortfolioItem::where('student_id', $fx['a']->id)->firstOrFail());
    expect($item->status)->toBe('submitted');
});

it('lets a head of department approve a submitted portfolio item', function () {
    $fx = s6Fixture();
    $item = inSchool($fx['school'], fn () => Portfolio::submit($fx['a'], ['title' => 'Model volcano', 'reflection' => 'Lava worked.']));

    $this->actingAs($fx['head'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/engagement/portfolio/{$item->id}/approve")->assertRedirect();
    expect(inSchool($fx['school'], fn () => $item->fresh()->status))->toBe('approved');
});

it('records achievements and shows them on the student tab, with volunteer hours', function () {
    $fx = s6Fixture();
    $this->actingAs($fx['teacher'])->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/engagement/achievements', ['student_id' => $fx['a']->id, 'kind' => 'volunteer', 'title' => 'Beach clean', 'hours' => 3.5])
        ->assertRedirect();

    inSchool($fx['school'], function () use ($fx) {
        expect(Achievements::volunteerHours($fx['a']))->toBe(3.5);
        $teacher = $fx['teacher'];
        $keys = collect(Slots::for(Slots::STUDENT_TABS, $teacher, $fx['a']))->map(fn ($s) => $s->key());
        expect($keys)->toContain('achievements');
    });

    s6Get($fx, $fx['teacher'], '/sis/students/'.$fx['a']->id)->assertOk();
});

it('shows the engagement page to a teacher with their own students', function () {
    $fx = s6Fixture();
    s6Get($fx, $fx['teacher'], '/sis/engagement?tab=journal&student='.$fx['a']->id)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'journal')->where('student.id', $fx['a']->id));
    s6Get($fx, $fx['teacher'], '/sis/engagement?tab=journal&student='.$fx['b']->id)->assertStatus(404);
});

it('does not let a parent open a journal photo for an entry that is not approved', function () {
    $fx = s6Fixture();
    $entry = inSchool($fx['school'], fn () => JournalEntry::create([
        'student_id' => $fx['a']->id, 'author_id' => $fx['teacher']->id, 'observed_on' => '2026-12-10',
        'observation' => 'Draft only', 'photo_path' => 'sis/journal/none.jpg', 'status' => 'draft',
    ]));
    $this->actingAs($fx['guardian'], 'parent')->get('/parent/sis/journal/'.$entry->id.'/photo?e=9999999999&s=x')->assertNotFound();
});
