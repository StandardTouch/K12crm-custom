<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AuditLog;
use App\Models\Sis\Handoff;
use App\Models\Sis\ReconciliationItem;
use App\Services\Sis\Handoffs;
use Inertia\Testing\AssertableInertia;

function hhQueued(string $slug, int $intake = 2026, bool $twin = false): array
{
    $school = s1School($slug, true);
    s1Year($school);
    if ($twin) {
        [$other] = s1Family($school, 'First', '0504010101');
        s1Child($school, $other, 'Huda', 'Twin');
    }
    [$family] = s1Family($school, 'Second', '0504020202');
    $child = s1Child($school, $family, 'Huda', 'Twin');
    $app = s1Application($school, $child, null, null, $intake);
    s1Enrol($school, $app);

    return ['school' => $school, 'handoff' => inSchool($school, fn () => Handoff::firstOrFail())];
}

it('writes a history row for waiting and review', function () {
    $f = hhQueued('hh-review', 2026, true);
    $admin = staffIn($f['school'], 'School administrator');
    inSchool($f['school'], fn () => Handoffs::approve($f['handoff'], $admin));

    inSchool($f['school'], function () use ($admin) {
        $rows = AuditLog::where('action', 'handoff.status')->orderBy('id')->get();
        expect($rows[0]->before['status'])->toBeNull()->and($rows[0]->after['status'])->toBe('waiting')
            ->and($rows[1]->after['status'])->toBe('review')->and($rows[1]->after['kind'])->toBe('student_match')
            ->and($rows[1]->user_id)->toBe($admin->id);
    });
});

it('writes a failed history row with the acting user', function () {
    $f = hhQueued('hh-failed', 2027);
    $admin = staffIn($f['school'], 'School administrator');
    inSchool($f['school'], fn () => Handoffs::approve($f['handoff'], $admin));

    inSchool($f['school'], function () use ($admin) {
        $row = AuditLog::where('action', 'handoff.status')->orderByDesc('id')->first();
        expect($row->before['status'])->toBe('waiting')->and($row->after['status'])->toBe('failed')->and($row->user_id)->toBe($admin->id);
    });
});

it('records hold with the user and note', function () {
    $f = hhQueued('hh-hold', 2026, true);
    $admin = staffIn($f['school'], 'School administrator');
    inSchool($f['school'], fn () => Handoffs::approve($f['handoff'], $admin));
    $item = inSchool($f['school'], fn () => ReconciliationItem::firstOrFail());

    $this->actingAs($admin)->withSession(['school_id' => $f['school']->id])
        ->post('/sis/handoff/review/'.$item->id.'/hold', ['note' => 'Ask the family'])->assertRedirect();

    inSchool($f['school'], function () use ($admin) {
        $row = AuditLog::where('action', 'handoff.hold')->first();
        expect($row->user_id)->toBe($admin->id)->and($row->after['note'])->toBe('Ask the family');
    });
});

it('shows the failure once and links to setup', function () {
    $f = hhQueued('hh-screen', 2027);
    inSchool($f['school'], fn () => Handoffs::approve($f['handoff']));
    $registrar = staffIn($f['school'], 'Registrar');

    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->get('/sis/handoff?tab=failed')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('handoffs.data.0.errorCode', 'no_year')->where('canSetup', true)
            ->where('handoffs.data.0.history', fn ($h) => count($h) > 0 && ! str_contains(json_encode($h), 'academic year')));

    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->post('/sis/handoff/'.$f['handoff']->id.'/retry')
        ->assertSessionHas('error', __('sis_handoff.flash_failed_short'));
});

it('gives a school B user 404 retrying a school A handoff', function () {
    $f = hhQueued('hh-a', 2027);
    $b = s1School('hh-b', true);
    $outsider = staffIn($b, 'Registrar');

    $this->actingAs($outsider)->withSession(['school_id' => $b->id])
        ->post('/sis/handoff/'.$f['handoff']->id.'/retry')->assertNotFound();
});
