<?php

require_once __DIR__.'/../../Support/SisLaneEHelpers.php';

use App\Jobs\ApplyRolloverRun;
use App\Models\Sis\AuditLog;
use App\Models\Sis\Enrollment;
use App\Models\Sis\LifecycleEvent;
use App\Models\Sis\RolloverItem;
use App\Models\Sis\RolloverRun;
use App\Services\Sis\Rollover;
use App\Support\Tenant;
use Illuminate\Support\Facades\Queue;

function rjFixture(string $slug, int $children = 2): array
{
    $e = eSchool($slug);
    for ($i = 0; $i < $children; $i++) {
        [$family] = s1Family($e['school'], "Rj{$i}", '05'.random_int(10000000, 99999999));
        $child = s1Child($e['school'], $family, "Kid{$i}", 'Rj');
        eEnrol($e['school'], $e['from'], $child, $e['campus']->id, $e['grade3']->id);
    }
    $registrar = staffIn($e['school'], 'Registrar');
    $run = inSchool($e['school'], fn () => Rollover::preview($e['from'], $e['to']));
    // The pre-apply backup reads information_schema, which SQLite does not have.
    inSchool($e['school'], fn () => $run->forceFill(['backup_path' => 'test-backup'])->save());

    return $e + compact('run', 'registrar');
}

function rjAs($test, array $f)
{
    return $test->actingAs($f['registrar'])->withSession(['school_id' => $f['school']->id]);
}

it('dispatches the job on apply and leaves the run applying', function () {
    $f = rjFixture('rj-dispatch');
    Queue::fake();

    rjAs($this, $f)->post("/sis/rollover/{$f['run']->id}/apply")->assertRedirect();

    Queue::assertPushed(ApplyRolloverRun::class);
    inSchool($f['school'], fn () => expect($f['run']->fresh()->status)->toBe('applying'));
});

it('records the applying user on each lifecycle event and keeps the tenant', function () {
    $f = rjFixture('rj-actor');

    inSchool($f['school'], function () use ($f) {
        expect(Rollover::apply($f['run'], $f['registrar'])->status)->toBe('done')
            ->and(Tenant::id())->toBe($f['school']->id);
        $events = LifecycleEvent::all();
        expect($events)->toHaveCount(2)
            ->and($events->pluck('actor_id')->unique()->all())->toBe([$f['registrar']->id])
            ->and($events->pluck('approved_by')->unique()->all())->toBe([$f['registrar']->id]);
    });
});

it('processes in chunks until done', function () {
    $f = rjFixture('rj-chunk', 7);
    Queue::fake();

    inSchool($f['school'], function () use ($f) {
        $run = Rollover::apply($f['run'], $f['registrar']);
        expect(Rollover::processChunk($run, 5))->toBeTrue()
            ->and(RolloverItem::where('status', 'applied')->count())->toBe(5)
            ->and(RolloverItem::where('status', 'pending')->count())->toBe(2)
            ->and(Rollover::processChunk($run, 5))->toBeFalse()
            ->and($run->fresh()->status)->toBe('done');
    });
});

it('stops an applying run and resume finishes it without doing anything twice', function () {
    $f = rjFixture('rj-stop');
    Queue::fake();
    rjAs($this, $f)->post("/sis/rollover/{$f['run']->id}/apply");

    rjAs($this, $f)->post("/sis/rollover/{$f['run']->id}/stop")->assertRedirect();
    inSchool($f['school'], function () use ($f) {
        $run = $f['run']->fresh();
        expect($run->status)->toBe('failed')->and(AuditLog::where('action', 'rollover.stop')->count())->toBe(1);
        // A chunk that was already queued does nothing, and does not mark the run done.
        expect(Rollover::processChunk($run, 25))->toBeFalse()->and($run->fresh()->status)->toBe('failed');
    });

    rjAs($this, $f)->post("/sis/rollover/{$f['run']->id}/retry")->assertRedirect();
    inSchool($f['school'], function () use ($f) {
        (new ApplyRolloverRun($f['school']->id, $f['run']->id))->handle();
        expect($f['run']->fresh()->status)->toBe('done')
            ->and(Enrollment::where('academic_year_id', $f['to']->id)->count())->toBe(2);
    });
});

it('marks the run failed when the job fails', function () {
    $f = rjFixture('rj-fail');
    Queue::fake();

    inSchool($f['school'], function () use ($f) {
        Rollover::apply($f['run'], $f['registrar']);
        (new ApplyRolloverRun($f['school']->id, $f['run']->id))->failed(new RuntimeException('x'));
        expect($f['run']->fresh()->status)->toBe('failed')->and(AuditLog::where('action', 'rollover.failed')->count())->toBe(1);
    });
});

it('needs a reason to change a proposed action, and audits it', function () {
    $f = rjFixture('rj-override');
    $item = inSchool($f['school'], fn () => RolloverItem::firstOrFail());
    $url = "/sis/rollover/{$f['run']->id}/items";

    rjAs($this, $f)->patch($url, ['ids' => [$item->id], 'action' => 'retain'])->assertSessionHasErrors('reason');
    rjAs($this, $f)->patch($url, ['ids' => [$item->id], 'action' => 'retain', 'reason' => 'Repeats the year'])->assertSessionHasNoErrors();
    rjAs($this, $f)->patch($url, ['ids' => [$item->id], 'sectionId' => null])->assertSessionHasNoErrors();

    inSchool($f['school'], function () use ($item) {
        $log = AuditLog::where('action', 'rollover.item.override')->orderBy('id')->first();
        expect($item->fresh()->chosen_action)->toBe('retain')
            ->and($log->before['chosen_action'])->toBe('promote')
            ->and($log->after['reason'])->toBe('Repeats the year');
    });
});

it('marks a run stale after ten minutes', function () {
    $f = rjFixture('rj-stale');
    Queue::fake();
    rjAs($this, $f)->post("/sis/rollover/{$f['run']->id}/apply");
    RolloverRun::withoutGlobalScopes()->whereKey($f['run']->id)->toBase()->update(['updated_at' => now()->subMinutes(11)]);

    rjAs($this, $f)->getJson("/sis/rollover/{$f['run']->id}/status")->assertOk()->assertJson(['stale' => true]);
});

it('gives 404 to another school and 403 to a teacher on stop', function () {
    $f = rjFixture('rj-a');
    $b = rjFixture('rj-b');

    rjAs($this, $b)->post("/sis/rollover/{$f['run']->id}/stop")->assertNotFound();
    $teacher = staffIn($f['school'], 'Teacher');
    $this->actingAs($teacher)->withSession(['school_id' => $f['school']->id])
        ->post("/sis/rollover/{$f['run']->id}/stop")->assertForbidden();
});
