<?php

use App\Models\Campus;
use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\AuditLog;
use App\Models\Sis\CampusUser;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\Term;
use App\Models\User;
use App\Services\DemoData;
use App\Services\Sis\Sis;
use App\Services\Sis\SisAudit;
use App\Services\Sis\SisDemo;
use App\Services\Sis\SisPolicy;
use App\Support\Access;
use App\Support\SisAccess;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** A school with its main campus id, SIS on or off. */
function sisSchool(string $slug, bool $on): School
{
    $school = makeSchool($slug);
    if ($on) {
        $school->forceFill(['sis_enabled' => true, 'sis_enabled_at' => now()])->save();
    }

    return $school->fresh();
}

function mainCampusId(School $school): int
{
    return inSchool($school, fn () => Campus::first()->id);
}

/** Year payload for the wizard, with one term and one grading period inside it. */
function yearPayload(int $campusId, array $overrides = []): array
{
    return array_merge([
        'campus_id' => $campusId,
        'name' => '2026-2027',
        'starts_on' => '2026-09-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'terms' => [
            [
                'name' => 'Term 1', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-17',
                'grading_periods' => [['name' => 'Period 1A', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-17']],
            ],
            [
                'name' => 'Term 2', 'starts_on' => '2027-01-04', 'ends_on' => '2027-03-31',
                'grading_periods' => [],
            ],
        ],
    ], $overrides);
}

it('serves SIS to a school that has it on and returns 404 to a school that does not', function () {
    $a = sisSchool('alpha', true);
    $b = sisSchool('bravo', false);
    $staffA = staffIn($a, 'School administrator');
    $staffB = staffIn($b, 'School administrator');

    $this->actingAs($staffA)->withSession(['school_id' => $a->id])->get('/sis')->assertOk();
    $this->actingAs($staffB)->withSession(['school_id' => $b->id])->get('/sis')->assertNotFound();
    $this->actingAs($staffB)->withSession(['school_id' => $b->id])->get('/s/bravo/sis')->assertNotFound();
    $this->actingAs($staffA)->get('/s/alpha/sis')->assertOk();
});

it('serves the SIS setup pages to a school that has SIS on', function () {
    $a = sisSchool('alpha', true);
    $staff = staffIn($a, 'School administrator');

    $this->actingAs($staff)->withSession(['school_id' => $a->id])->get('/sis/setup')->assertOk();
    $this->actingAs($staff)->withSession(['school_id' => $a->id])->get('/sis/setup/years')->assertOk();
});

it('registers the SIS route names once, and the school-prefixed mount under its own names', function () {
    expect(Route::has('sis.home'))->toBeTrue()
        ->and(Route::has('sis.setup.years'))->toBeTrue()
        ->and(Route::has('scoped.sis.home'))->toBeTrue()
        ->and(Route::has('sis.no_such_page.index'))->toBeFalse();
});

it('stops a parent of a school with SIS off from SIS routes, and lets a parent of an SIS school through', function () {
    $a = sisSchool('alpha', true);
    $b = sisSchool('bravo', false);
    // A probe route with the same middleware the SIS parent files will use.
    Route::middleware(['web', \App\Http\Middleware\EnsureSisEnabled::class])->get('/sis-probe-parent', fn () => 'ok');

    [, $guardianA] = familyIn($a);
    [, $guardianB] = familyIn($b);

    $this->actingAs($guardianA, 'parent')->get('/sis-probe-parent')->assertOk();
    $this->actingAs($guardianB, 'parent')->get('/sis-probe-parent')->assertNotFound();
});

it('visits only the schools with SIS on in the job helper, and restores the tenant after', function () {
    $a = sisSchool('alpha', true);
    $b = sisSchool('bravo', false);
    $c = sisSchool('charlie', true);

    $visited = [];
    Sis::forEachEnabledSchool(function (School $school) use (&$visited) {
        $visited[] = $school->id;
        expect(Tenant::id())->toBe($school->id);
    });

    expect($visited)->toBe([$a->id, $c->id])->and($visited)->not->toContain($b->id)
        ->and(Tenant::school())->toBeNull();
});

it('lets only a super admin open the platform page, and gives a school admin 403', function () {
    $a = sisSchool('alpha', false);
    $schoolAdmin = staffIn($a, 'School administrator');
    $super = User::create(['name' => 'Super', 'email' => 'super@test.example', 'password' => bcrypt('secret'), 'is_super_admin' => true]);

    $this->actingAs($schoolAdmin)->get('/platform/schools')->assertForbidden();
    $this->actingAs($super)->get('/platform/schools')->assertOk();
});

it('lets a super admin switch SIS on for a school and writes an audit row', function () {
    $a = sisSchool('alpha', false);
    $super = User::create(['name' => 'Super', 'email' => 'super@test.example', 'password' => bcrypt('secret'), 'is_super_admin' => true]);

    $this->actingAs($super)->post('/platform/schools/'.$a->id.'/sis', ['enabled' => true])->assertRedirect();

    $a->refresh();
    expect($a->sis_enabled)->toBeTrue()->and($a->sis_enabled_by)->toBe($super->id)->and($a->sis_enabled_at)->not->toBeNull();

    $log = AuditLog::withoutGlobalScopes()->where('action', 'sis.enable')->first();
    expect($log)->not->toBeNull()
        ->and($log->school_id)->toBe($a->id)
        ->and($log->user_id)->toBe($super->id)
        ->and($log->source)->toBe('ui')
        ->and($log->before)->toBe(['sis_enabled' => false])
        ->and($log->after)->toBe(['sis_enabled' => true]);

    $this->actingAs($super)->post('/platform/schools/'.$a->id.'/sis', ['enabled' => false])->assertRedirect();
    expect($a->fresh()->sis_enabled)->toBeFalse();
    expect(AuditLog::withoutGlobalScopes()->where('action', 'sis.disable')->exists())->toBeTrue();
});

it('gives a school administrator no school data access from the super admin flag alone', function () {
    $a = sisSchool('alpha', true);
    $super = User::create(['name' => 'Super', 'email' => 'super@test.example', 'password' => bcrypt('secret'), 'is_super_admin' => true]);
    $super->schools()->attach($a->id);

    // The flag does not grant a permission. Without a role, the school's staff pages refuse.
    $this->actingAs($super)->withSession(['school_id' => $a->id])->get('/sis/setup')->assertForbidden();
});

it('creates an academic year with its terms and grading periods through the wizard', function () {
    $a = sisSchool('alpha', true);
    $staff = staffIn($a, 'School administrator');
    $campus = mainCampusId($a);

    $this->actingAs($staff)->withSession(['school_id' => $a->id])
        ->post('/sis/setup/years', yearPayload($campus))
        ->assertRedirect();

    inSchool($a, function () use ($campus) {
        $year = AcademicYear::where('name', '2026-2027')->firstOrFail();
        expect($year->campus_id)->toBe($campus)->and($year->status)->toBe('active')
            ->and($year->terms()->count())->toBe(2)
            ->and(Term::where('name', 'Term 1')->first()->gradingPeriods()->count())->toBe(1)
            ->and(GradingPeriod::count())->toBe(1);
    });
});

it('rejects a second active year on the same campus', function () {
    $a = sisSchool('alpha', true);
    $staff = staffIn($a, 'School administrator');
    $campus = mainCampusId($a);

    $this->actingAs($staff)->withSession(['school_id' => $a->id])->post('/sis/setup/years', yearPayload($campus));
    $this->actingAs($staff)->withSession(['school_id' => $a->id])
        ->post('/sis/setup/years', yearPayload($campus, ['name' => '2027-2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-06-30', 'terms' => []]))
        ->assertSessionHasErrors('status');

    inSchool($a, fn () => expect(AcademicYear::count())->toBe(1));
});

it('rejects terms that fall outside the year and overlapping terms', function () {
    $a = sisSchool('alpha', true);
    $staff = staffIn($a, 'School administrator');
    $campus = mainCampusId($a);

    $outside = yearPayload($campus, ['status' => 'draft']);
    $outside['terms'][1]['ends_on'] = '2027-08-01';
    $this->actingAs($staff)->withSession(['school_id' => $a->id])->post('/sis/setup/years', $outside)
        ->assertSessionHasErrors('terms.1.ends_on');

    $overlap = yearPayload($campus, ['status' => 'draft']);
    $overlap['terms'][1]['starts_on'] = '2026-12-01';
    $this->actingAs($staff)->withSession(['school_id' => $a->id])->post('/sis/setup/years', $overlap)
        ->assertSessionHasErrors('terms.1.ends_on');
});

it('keeps academic years of one school out of another school', function () {
    $a = sisSchool('alpha', true);
    $b = sisSchool('bravo', true);
    $staffB = staffIn($b, 'School administrator');
    $yearA = inSchool($a, fn () => AcademicYear::create(['name' => 'Only A', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => 'draft']));

    $this->actingAs($staffB)->withSession(['school_id' => $b->id])->get('/sis/setup/years/'.$yearA->id.'/edit')->assertNotFound();
});

it('sends a school-prefixed year update to the right school', function () {
    $a = sisSchool('alpha', true);
    $staff = staffIn($a, 'School administrator');
    $campus = mainCampusId($a);
    $this->actingAs($staff)->withSession(['school_id' => $a->id])->post('/sis/setup/years', yearPayload($campus, ['status' => 'draft']));
    $year = inSchool($a, fn () => AcademicYear::first());

    $this->actingAs($staff)->withSession(['school_id' => $a->id])
        ->put('/s/alpha/sis/setup/years/'.$year->id, yearPayload($campus, ['status' => 'active']))
        ->assertRedirect();

    inSchool($a, fn () => expect($year->fresh()->status)->toBe('active'));
});

it('shows only the nav entries whose route exists and whose permission the user holds', function () {
    $a = sisSchool('alpha', true);
    // Teacher sees home first, then students and attendance (S1); other lanes add more entries in nav order.
    $teacher = staffIn($a, 'Teacher');
    $this->actingAs($teacher)->withSession(['school_id' => $a->id])->get('/sis')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sis.enabled', true)
            ->where('sis.nav', fn ($nav) => count($nav) >= 3)
            ->where('sis.nav.0.label', 'sis_nav.home')
            ->where('sis.nav.1.label', 'sis_nav.students')
            ->where('sis.nav.1.href', '/sis/students')
            ->where('sis.nav.2.label', 'sis_nav.attendance'));

    // A user with only the SIS access permission sees home and no students entry.
    setPermissionsTeam($a);
    $limited = Role::create(['name' => 'Limited SIS', 'guard_name' => 'web', 'school_id' => $a->id]);
    $limited->syncPermissions(['sis.access']);
    $user = staffIn($a, 'Limited SIS', 'limited@alpha.test');
    $this->actingAs($user)->withSession(['school_id' => $a->id])->get('/sis')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('sis.nav', 1)->where('sis.nav.0.label', 'sis_nav.home'));
});

it('shows no SIS nav when SIS is off for the school', function () {
    $b = sisSchool('bravo', false);
    $staff = staffIn($b, 'School administrator');

    $this->actingAs($staff)->withSession(['school_id' => $b->id])->get('/')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('sis.enabled', false)->has('sis.nav', 0));
});

it('gives each SIS role the permissions in its list, and keeps the Principal extras', function () {
    expect(Access::expand(Access::ROLES['Teacher']))->toContain('sis_attendance.take')->not->toContain('sis_attendance.amend')
        ->and(Access::expand(Access::ROLES['Homeroom teacher']))->toContain('sis_attendance.amend_own')->not->toContain('sis_attendance.amend')
        ->and(Access::expand(Access::ROLES['Registrar']))->toContain('sis_notices.send_wide', 'sis_exams.approve', 'sis_progression.manage', 'sis_families.conferences')
        ->and(Access::expand(Access::ROLES['Head of department']))->not->toContain('sis_exams.approve')->not->toContain('sis_grades.correct_all')
        ->and(Access::expand(Access::ROLES['Registrar']))->toContain('sis_students.view_sensitive')
        ->and(Access::expand(Access::ROLES['Nurse']))->toContain('sis_clinic.edit')->not->toContain('sis_grades.view')
        ->and(Access::expand(Access::ROLES['Principal']))->toContain('sis_reports.approve', 'sis_audit.view', 'sis_students.view', 'sis.access')
        ->and(Access::expand(Access::ROLES['Principal']))->not->toContain('sis_safeguarding.view', 'sis_clinic.view', 'sis_support.view', 'group.view')
        ->and(Access::expand(Access::ROLES['Student']))->toBe([]);
    expect(SisAccess::permissions())->toContain('sis.access', 'sis_ai.use')
        ->and(Access::allPermissions())->toContain('sis_grades.lock', 'sis_grades.unlock')
        ->and(Access::expand(Access::ROLES['Principal']))->toContain('sis_grades.unlock');
});

it('writes an audit row through SisAudit with the actor and the school of the subject', function () {
    $a = sisSchool('alpha', true);
    $staff = staffIn($a, 'School administrator');

    $this->actingAs($staff);
    $row = SisAudit::record('test.action', $a, ['x' => 1], ['x' => 2], 'ui');

    expect($row->school_id)->toBe($a->id)
        ->and($row->user_id)->toBe($staff->id)
        ->and($row->source)->toBe('ui')
        ->and($row->action)->toBe('test.action')
        ->and($row->before)->toBe(['x' => 1])
        ->and($row->created_at)->not->toBeNull();
});

it('returns the campuses a user is bound to, and null when none (all campuses)', function () {
    $a = sisSchool('alpha', true);
    $staff = staffIn($a, 'Admissions officer');
    $campusId = mainCampusId($a);

    inSchool($a, function () use ($staff) {
        expect(SisPolicy::campusIds($staff))->toBeNull();
    });

    inSchool($a, function () use ($staff, $campusId, $a) {
        CampusUser::create(['school_id' => $a->id, 'campus_id' => $campusId, 'user_id' => $staff->id]);
        expect(SisPolicy::campusIds($staff))->toBe([$campusId]);
    });
});

it('does not return campus links from another school', function () {
    $a = sisSchool('alpha', true);
    $b = sisSchool('bravo', true);
    $staff = staffIn($b, 'Admissions officer');
    $campusA = mainCampusId($a);

    inSchool($a, function () use ($staff, $campusA, $a) {
        CampusUser::create(['school_id' => $a->id, 'campus_id' => $campusA, 'user_id' => $staff->id]);
    });

    inSchool($b, function () use ($staff) {
        expect(SisPolicy::campusIds($staff))->toBeNull();
    });
});

it('loads the SIS demo years into a demo school once, and clears them with the demo data', function () {
    $a = sisSchool('alpha', true);
    $a->forceFill(['is_demo' => true])->save();

    SisDemo::load($a);
    SisDemo::load($a);

    inSchool($a, function () {
        $year = AcademicYear::where('name', '2026-2027')->firstOrFail();
        // The demo also carries the draft 2027-2028 intake year.
        expect(AcademicYear::count())->toBe(2)
            ->and($year->status)->toBe('active')
            ->and($year->is_demo)->toBeTrue()
            ->and($year->terms()->count())->toBe(3)
            ->and(GradingPeriod::count())->toBe(9);
    });

    SisDemo::clear($a->fresh());
    inSchool($a, fn () => expect(AcademicYear::count())->toBe(0));
});

it('removes SIS demo rows when the CRM demo data is removed', function () {
    $a = sisSchool('alpha', true);
    $a->forceFill(['is_demo' => true])->save();
    SisDemo::load($a);

    DemoData::remove($a->id);

    inSchool($a, fn () => expect(AcademicYear::count())->toBe(0));
    expect($a->fresh()->sis_enabled)->toBeTrue();
});

it('keeps real (non-demo) rows in a school that is not a demo school when clearing', function () {
    $real = sisSchool('real', true);
    inSchool($real, fn () => AcademicYear::create(['name' => 'Real year', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => 'draft', 'is_demo' => false]));

    SisDemo::clear($real);

    inSchool($real, fn () => expect(AcademicYear::where('name', 'Real year')->exists())->toBeTrue());
});

it('does not touch the legacy sis_sync_logs table when clearing', function () {
    expect(DB::getSchemaBuilder()->hasTable('sis_sync_logs'))->toBeTrue();
    $a = sisSchool('alpha', true);
    $a->forceFill(['is_demo' => true])->save();

    expect(array_keys(SisDemo::clear($a)))->not->toContain('sis_sync_logs');
});

it('keeps school setup when SIS is switched off, and never deletes data on disable', function () {
    $a = sisSchool('alpha', true);
    $staff = staffIn($a, 'School administrator');
    $campus = mainCampusId($a);
    $this->actingAs($staff)->withSession(['school_id' => $a->id])->post('/sis/setup/years', yearPayload($campus));

    Sis::disable($a);

    inSchool($a, fn () => expect(AcademicYear::count())->toBe(1));
    $this->actingAs($staff)->withSession(['school_id' => $a->id])->get('/sis')->assertNotFound();
});

afterEach(function () {
    Tenant::clear();
    app(PermissionRegistrar::class)->setPermissionsTeamId(null);
});

/** Sets the spatie team to a school, for building roles by hand in a test. */
function setPermissionsTeam(School $school): void
{
    app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
}

it('seeds the super admin, turns SIS on for the demo schools, and loads their SIS demo data', function () {
    $this->seed(\Database\Seeders\DemoSeeder::class);

    $super = User::where('email', 'super@standardtouch.demo')->firstOrFail();
    expect($super->is_super_admin)->toBeTrue();

    $demo = School::where('is_demo', true)->get();
    expect($demo)->not->toBeEmpty();
    foreach ($demo as $school) {
        expect($school->sis_enabled)->toBeTrue()
            ->and($school->sis_enabled_by)->toBe($super->id);
        inSchool($school, fn () => expect(AcademicYear::where('name', '2026-2027')->where('status', 'active')->exists())->toBeTrue());
    }

    // One demo sign-in per SIS role in each demo school.
    $school = $demo->first();
    foreach (array_keys(\App\Support\SisAccess::ROLES) as $role) {
        $email = \Illuminate\Support\Str::slug($role).'@'.$school->slug.'.demo';
        expect(User::where('email', $email)->exists())->toBeTrue();
    }
});

it('returns the active year for a campus, or the all-campus year, and null when none is active', function () {
    $a = sisSchool('alpha', true);
    $campus = mainCampusId($a);
    inSchool($a, function () use ($campus) {
        AcademicYear::create(['campus_id' => $campus, 'name' => 'Campus year', 'starts_on' => '2026-09-01', 'ends_on' => '2027-06-30', 'status' => 'active']);
    });

    inSchool($a, function () use ($campus) {
        expect(Sis::currentYear($campus)?->name)->toBe('Campus year')
            ->and(Sis::currentYear(null)?->name)->toBe('Campus year');
    });

    inSchool($a, function () {
        AcademicYear::where('name', 'Campus year')->update(['status' => 'closed']);
        expect(Sis::currentYear(null))->toBeNull();
    });
});
