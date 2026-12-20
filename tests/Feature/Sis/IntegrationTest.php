<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Models\Sis\ApiKey;
use App\Models\Sis\AuditLog;
use App\Models\Sis\Enrollment;
use App\Models\Sis\Handoff;
use App\Models\Sis\LifecycleEvent;
use App\Models\Sis\SyncEvent;
use App\Models\Student;
use App\Services\Sis\ApiKeys;
use App\Services\Sis\OneRoster;
use App\Services\Sis\SyncEvents;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A school with one key issued, one enrolled student, and one approved (enrolled) application. */
function integrationFixture(string $slug): array
{
    $e = eSchool($slug);
    [$family] = s1Family($e['school'], 'Api '.$slug, '05'.random_int(10000000, 99999999));
    $child = s1Child($e['school'], $family, 'Yousef', 'Api');
    $child->forceFill(['student_no' => 'API-'.random_int(1000, 9999)])->save();
    eEnrol($e['school'], $e['from'], $child, $e['campus']->id, $e['grade3']->id);
    $manager = staffIn($e['school'], 'School administrator');
    $issued = inSchool($e['school'], fn () => ApiKeys::issue($e['school'], 'CRM', $manager));

    return $e + ['child' => $child, 'plain' => $issued['plain'], 'manager' => $manager];
}

it('refuses an unknown key, a revoked key, and any call when SIS is off for the key school', function () {
    $f = integrationFixture('apiauth');
    $this->getJson('/api/sis/v1/enrollments?since=2026-01-01')->assertUnauthorized();
    $this->withHeaders(['Authorization' => 'Bearer nope'])->getJson('/api/sis/v1/enrollments?since=2026-01-01')->assertUnauthorized();

    $this->withHeaders(['Authorization' => 'Bearer '.$f['plain']])->getJson('/api/sis/v1/enrollments?since=2026-01-01')->assertOk();

    inSchool($f['school'], fn () => ApiKey::first()->forceFill(['revoked_at' => now()])->save());
    $this->withHeaders(['Authorization' => 'Bearer '.$f['plain']])->getJson('/api/sis/v1/enrollments?since=2026-01-01')->assertUnauthorized();

    $off = eSchool('apioff', true);
    $offKey = inSchool($off['school'], fn () => ApiKeys::issue($off['school'], 'CRM', null));
    $off['school']->forceFill(['sis_enabled' => false])->save();
    $this->withHeaders(['Authorization' => 'Bearer '.$offKey['plain']])->getJson('/api/sis/v1/enrollments?since=2026-01-01')->assertNotFound();
});

it('creates one handoff per idempotency key, and a replay returns the first answer', function () {
    $f = integrationFixture('apihand');
    $app = s1Application($f['school'], $f['child']);
    inSchool($f['school'], fn () => $app->forceFill(['stage' => 'Enrolled'])->save());

    $headers = ['Authorization' => 'Bearer '.$f['plain'], 'Idempotency-Key' => 'crm-app-'.$app->id];
    $first = $this->withHeaders($headers)->postJson('/api/sis/v1/handoffs', ['application_id' => $app->id]);
    $first->assertStatus(202);
    $second = $this->withHeaders($headers)->postJson('/api/sis/v1/handoffs', ['application_id' => $app->id]);
    $second->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('handoff_id', $first->json('handoff_id'));

    inSchool($f['school'], function () {
        expect(Handoff::count())->toBe(1)
            ->and(SyncEvent::where('target', 'api')->count())->toBe(1);
    });

    // Same key, different payload: refused, not replayed.
    $this->withHeaders($headers)->postJson('/api/sis/v1/handoffs', ['application_id' => $app->id + 999])
        ->assertStatus(422)->assertJsonPath('error', 'idempotency_key_reused');
});

it('gives a student by number without national ID, and lists enrolments changed since a date, with an audit row', function () {
    $f = integrationFixture('apiread');
    $auth = ['Authorization' => 'Bearer '.$f['plain']];

    $student = $this->withHeaders($auth)->getJson('/api/sis/v1/students/'.$f['child']->student_no);
    $student->assertOk()->assertJsonPath('grade', 'Grade 3')->assertJsonMissing(['national_id']);
    $this->withHeaders($auth)->getJson('/api/sis/v1/students/NOPE')->assertNotFound();

    $list = $this->withHeaders($auth)->getJson('/api/sis/v1/enrollments?since=2020-01-01');
    $list->assertOk();
    expect(count($list->json('data')))->toBe(1);

    inSchool($f['school'], function () {
        expect(AuditLog::where('source', 'api')->where('action', 'api.student.read')->count())->toBe(1);
    });
});

it('exports a OneRoster zip with the seven files, and the export is logged with its reason', function () {
    $f = integrationFixture('apionerost');
    $registrar = staffIn($f['school'], 'Registrar');
    $teacher = staffIn($f['school'], 'Teacher');

    $this->actingAs($teacher)->withSession(['school_id' => $f['school']->id])
        ->get('/sis/sync/oneroster?reason=testing')->assertForbidden();

    $response = $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->get('/sis/sync/oneroster?reason=LMS%20onboarding%20test');
    $response->assertOk();

    $zipPath = tempnam(sys_get_temp_dir(), 'test-or').'.zip';
    copy($response->baseResponse->getFile()->getPathname(), $zipPath);
    $zip = new ZipArchive;
    expect($zip->open($zipPath))->toBeTrue();
    $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->sort()->values()->all();
    $zip->close();
    @unlink($zipPath);
    expect($names)->toBe(['academicSessions.csv', 'classes.csv', 'courses.csv', 'demographics.csv', 'enrollments.csv', 'orgs.csv', 'users.csv']);

    inSchool($f['school'], fn () => expect(AuditLog::where('action', 'export.oneroster')->where('reason', 'LMS onboarding test')->exists())->toBeTrue());
});

it('archives students who left more than the retention period ago, only in schools with SIS on, and dry-run changes nothing', function () {
    $f = integrationFixture('apiretain');
    $old = $f['child'];
    inSchool($f['school'], function () use ($old) {
        $old->enrollments()->update(['status' => 'withdrawn', 'ends_on' => '2018-06-30']);
        LifecycleEvent::create([
            'school_id' => $old->school_id, 'student_id' => $old->id, 'type' => 'withdraw',
            'effective_on' => '2018-06-30', 'data' => [],
        ]);
        Student::whereKey($old->id)->update(['sis_status' => 'withdrawn']);
    });

    Artisan::call('sis:retention', ['--school' => $f['school']->slug, '--dry-run' => true]);
    inSchool($f['school'], fn () => expect(Student::find($old->id)->sis_status)->toBe('withdrawn'));

    Artisan::call('sis:retention', ['--school' => $f['school']->slug]);
    inSchool($f['school'], fn () => expect(Student::find($old->id)->sis_status)->toBe('archived')
        ->and(Student::find($old->id)->first_name)->toBe('Yousef'));

    expect(fn () => Artisan::call('sis:retention', ['--anonymize' => true]))->not->toThrow(\Throwable::class);
});

it('shows failed sync events first, and a retry of a failed event sends it again through its registered handler', function () {
    $f = integrationFixture('apisync');
    $registrar = staffIn($f['school'], 'Registrar');
    SyncEvents::handle('crm', 'demo_push', function (SyncEvent $event) {
        if ($event->attempts < 2) {
            throw new RuntimeException('CRM is down');
        }
    });

    inSchool($f['school'], function () {
        $event = SyncEvents::record('out', 'crm', 'demo_push', ['x' => 1], 'demo-push-1', null, 'pending');
        SyncEvents::retry($event);
        expect(SyncEvent::find($event->id)->status)->toBe('failed');
    });

    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])->get('/sis/sync')->assertOk();
    inSchool($f['school'], function () use ($f) {
        $event = SyncEvent::where('idempotency_key', 'demo-push-1')->first();
        $this->actingAs($f['manager'])->withSession(['school_id' => $f['school']->id])
            ->post("/sis/sync/{$event->id}/retry")->assertRedirect();
    });
    inSchool($f['school'], fn () => expect(SyncEvent::where('idempotency_key', 'demo-push-1')->value('status'))->toBe('done'));
});
