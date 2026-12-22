<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AbsenceRequest;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\CampusUser;
use App\Models\Sis\StaffAssignment;
use App\Services\Sis\Attendance;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Two sections; the homeroom teacher is assigned to the first. A submitted register dated $age days ago. */
function registerFixture(int $age = 0): array
{
    $f = s1TeacherFixture();
    $homeroom = staffIn($f['school'], 'Homeroom teacher', 'home@alpha.test');
    $office = staffIn($f['school'], 'Registrar', 'office@alpha.test');
    $register = inSchool($f['school'], function () use ($f, $homeroom, $office, $age) {
        StaffAssignment::create(['user_id' => $homeroom->id, 'section_id' => $f['sectionOne']->id, 'role' => 'homeroom', 'starts_on' => Carbon::today()->subMonths(2)->toDateString()]);
        $register = Attendance::open($f['sectionOne'], Carbon::today()->subDays($age), $office);

        return Attendance::submit($register, $office);
    });

    return $f + compact('homeroom', 'office', 'register');
}

function mayAmend(array $f, $user): bool
{
    return inSchool($f['school'], fn () => Attendance::canAmend($user, AttendanceRegister::findOrFail($f['register']->id)));
}

it('stops a homeroom teacher opening a section they are not assigned to', function () {
    $f = registerFixture();

    $this->actingAs($f['homeroom'])->withSession(['school_id' => $f['school']->id])
        ->get("/sis/attendance/register/{$f['sectionTwo']->id}/".Carbon::today()->toDateString())->assertForbidden();
});

it('lets a homeroom teacher amend their own register only inside the window, which the school can change', function () {
    $f = registerFixture(8);
    $put = fn () => $this->actingAs($f['homeroom'])->withSession(['school_id' => $f['school']->id])
        ->put("/sis/attendance/registers/{$f['register']->id}/marks", ['changes' => [['student_id' => $f['a']->id, 'code' => 'A', 'reason' => 'Late news']]]);

    $put()->assertForbidden();

    $admin = staffIn($f['school'], 'School administrator', 'admin@alpha.test');
    $this->actingAs($admin)->withSession(['school_id' => $f['school']->id])->put('/sis/setup/attendance-settings', [
        'cutoffDay' => '09:00', 'cutoffAm' => '09:00', 'cutoffPm' => '14:00', 'cutoffAfterPeriod' => 15, 'amendWindowDays' => 10,
    ])->assertSessionHasNoErrors();

    $put()->assertRedirect()->assertSessionHasNoErrors();
});

it('limits a campus-bound attendance office to its campuses', function () {
    $f = registerFixture();
    expect(mayAmend($f, $f['office']))->toBeTrue();

    $other = s1Campus($f['school'], 'North');
    inSchool($f['school'], fn () => CampusUser::create(['user_id' => $f['office']->id, 'campus_id' => $other->id]));

    expect(mayAmend($f, $f['office']))->toBeFalse();
});

it('shows and lets a homeroom teacher decide absence requests for their own students only', function () {
    $f = registerFixture();
    [, $guardian] = s1Family($f['school'], 'Asker', '0513333333');
    [$mine, $theirs] = inSchool($f['school'], fn () => collect([$f['a'], $f['b']])->map(fn ($s) => AbsenceRequest::create([
        'student_id' => $s->id, 'guardian_id' => $guardian->id, 'date_from' => Carbon::today()->toDateString(), 'date_to' => Carbon::today()->toDateString(),
        'sessions' => 'all', 'reason' => 'Sick', 'status' => 'pending',
    ]))->all());
    $as = fn () => $this->actingAs($f['homeroom'])->withSession(['school_id' => $f['school']->id]);

    $as()->get('/sis/attendance/requests')->assertOk()->assertInertia(fn ($page) => $page
        ->has('requests', 1)->where('requests.0.id', $mine->id)->where('counts.pending', 1));
    $as()->post("/sis/attendance/requests/{$theirs->id}/decide", ['decision' => 'approved'])->assertNotFound();
    $as()->post("/sis/attendance/requests/{$mine->id}/decide", ['decision' => 'approved'])->assertRedirect();
});

it('removes sis_attendance.amend from the Homeroom teacher role in the sync migration', function () {
    $school = s1School('alpha', true);
    $role = function () use ($school) {
        app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);

        return Role::where('name', 'Homeroom teacher')->where('school_id', $school->id)->firstOrFail();
    };
    $role()->givePermissionTo('sis_attendance.amend');

    (require database_path('migrations/2026_12_23_000300_sync_sis_teaching_permissions.php'))->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($role()->hasPermissionTo('sis_attendance.amend'))->toBeFalse()
        ->and($role()->hasPermissionTo('sis_attendance.amend_own'))->toBeTrue();
});
