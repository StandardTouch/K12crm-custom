<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\EscalationContact;
use App\Models\Sis\NoticeDelivery;
use App\Models\Sis\PickupPerson;
use App\Models\Sis\PickupRelease;
use App\Models\Sis\SafetyIncident;
use App\Models\Sis\AuditLog;
use App\Notifications\Sis\IncidentEscalated;
use App\Services\Sis\Safety;
use App\Services\Sis\SisRuleException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

function sfFixture(): array
{
    $f = s1TeacherFixture();
    $f['principal'] = staffIn($f['school'], 'Safeguarding lead', 'principal-sf@alpha.test');

    return $f;
}

function sfAs($user, $school)
{
    return test()->actingAs($user, 'web')->withSession(['school_id' => $school->id]);
}

function sfIncident(array $f, array $extra = []): SafetyIncident
{
    return inSchool($f['school'], fn () => Safety::addIncident($f['a'], $extra + [
        'occurred_at' => now(), 'type' => 'injury', 'description' => 'SECRET-DETAIL fell on the stairs',
    ], $f['principal']));
}

it('escalates to a user who can see incidents and only that user acknowledges', function () {
    Notification::fake();
    $f = sfFixture();
    $incident = sfIncident($f, ['escalated_to' => $f['principal']->id]);
    Notification::assertSentTo($f['principal'], IncidentEscalated::class);

    sfAs($f['teacher'], $f['school'])->post("/sis/safety/incidents/{$incident->id}/acknowledge")->assertForbidden();
    sfAs($f['principal'], $f['school'])->post("/sis/safety/incidents/{$incident->id}/acknowledge")->assertSessionHas('success');

    expect(fn () => sfIncident($f, ['escalated_to' => $f['teacher']->id]))->toThrow(SisRuleException::class);
});

it('tells the family about an injury without the description, never for restricted ones', function () {
    $f = sfFixture();
    sfIncident($f, ['notify_parent' => true]);
    inSchool($f['school'], function () {
        $rows = NoticeDelivery::where('kind', 'incident')->get();
        expect($rows)->not->toBeEmpty()->and($rows->pluck('body')->implode(' '))->not->toContain('SECRET-DETAIL');
    });

    $restricted = sfIncident($f, ['restricted' => true]);
    expect(fn () => inSchool($f['school'], fn () => Safety::notifyParent($restricted, $f['principal'])))->toThrow(SisRuleException::class);
});

it('edits and closes an incident with an audit trail, then refuses edits', function () {
    $f = sfFixture();
    $incident = sfIncident($f);
    $body = ['type' => 'injury', 'description' => 'Updated'];

    sfAs($f['principal'], $f['school'])->put("/sis/safety/incidents/{$incident->id}", $body)->assertSessionHas('success');
    sfAs($f['principal'], $f['school'])->post("/sis/safety/incidents/{$incident->id}/close", ['note' => 'Seen by nurse'])->assertSessionHas('success');
    sfAs($f['principal'], $f['school'])->put("/sis/safety/incidents/{$incident->id}", $body)->assertSessionHasErrors('incident');

    inSchool($f['school'], fn () => expect(AuditLog::whereIn('action', ['safety.incident_update', 'safety.incident_close'])->count())->toBe(2));
});

it('logs a release only to a valid person, a permitted guardian or a typed name with a note', function () {
    $f = sfFixture();
    [$valid, $expired] = inSchool($f['school'], fn () => [
        PickupPerson::create(['student_id' => $f['a']->id, 'name' => 'Uncle Sami', 'active' => true]),
        PickupPerson::create(['student_id' => $f['a']->id, 'name' => 'Old Driver', 'active' => true, 'valid_to' => now()->subWeek()->toDateString()]),
    ]);
    $post = fn (array $data) => sfAs($f['teacher'], $f['school'])->post('/sis/safety/pickup/release', ['student_id' => $f['a']->id] + $data);

    $post(['pickup_person_id' => $valid->id])->assertSessionHas('success');
    $post(['pickup_person_id' => $expired->id])->assertSessionHasErrors('release');
    $post(['released_to_name' => 'Neighbour'])->assertSessionHasErrors('release');
    $post(['released_to_name' => 'Neighbour', 'note' => 'Mother phoned'])->assertSessionHas('success');
    sfAs($f['teacher'], $f['school'])->post('/sis/safety/pickup/release', ['student_id' => $f['b']->id, 'released_to_name' => 'X', 'note' => 'n'])->assertNotFound();

    inSchool($f['school'], fn () => expect(PickupRelease::count())->toBe(2));
});

it('lets editors manage contacts and pickup photos, and hides other schools', function () {
    Storage::fake('local');
    $f = sfFixture();
    $contact = inSchool($f['school'], fn () => EscalationContact::create(['type' => Safety::CONTACT_TYPES[0], 'name' => 'Nurse']));
    $person = inSchool($f['school'], fn () => PickupPerson::create(['student_id' => $f['a']->id, 'name' => 'Uncle', 'active' => true]));
    $other = s1School('beta', true);
    $outsider = staffIn($other, 'Safeguarding lead', 'p@beta.test');
    $body = ['type' => Safety::CONTACT_TYPES[0], 'name' => 'Head nurse'];

    sfAs($f['teacher'], $f['school'])->put("/sis/safety/contacts/{$contact->id}", $body)->assertForbidden();
    sfAs($outsider, $other)->put("/sis/safety/contacts/{$contact->id}", $body)->assertNotFound();
    sfAs($f['principal'], $f['school'])->put("/sis/safety/contacts/{$contact->id}", $body)->assertSessionHas('success');
    sfAs($f['principal'], $f['school'])->delete("/sis/safety/contacts/{$contact->id}")->assertSessionHas('success');

    sfAs($f['principal'], $f['school'])->post("/sis/safety/pickup/{$person->id}/photo", ['photo' => UploadedFile::fake()->create('a.jpg', 10, 'image/jpeg')])->assertSessionHas('success');
    sfAs($f['principal'], $f['school'])->get("/sis/safety/pickup/{$person->id}/photo")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    sfAs($outsider, $other)->get("/sis/safety/pickup/{$person->id}/photo")->assertNotFound();
});
