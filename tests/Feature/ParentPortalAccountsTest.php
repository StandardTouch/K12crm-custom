<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\Sis\Handoff;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Services\Guardians;
use App\Services\Inquiries;
use App\Services\Sis\Handoffs;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/../Support/SisS1Helpers.php';

beforeEach(function () {
    $this->school = makeSchool('portal');
    $this->officer = staffIn($this->school, 'Admissions officer');
});

/** Converts an inquiry through the real route and returns the application. */
function convertedApp($test, array $inquiry = []): Application
{
    $inq = inquiryIn($test->school, $inquiry + ['email' => 'Mum@Example.test']);
    $ids = inSchool($test->school, fn () => ['grade_id' => Grade::first()->id, 'campus_id' => Campus::first()->id]);
    $test->actingAs($test->officer, 'web')->withSession(['school_id' => $test->school->id])
        ->post('/inquiries/'.$inq->id.'/convert', $ids)->assertRedirect();
    auth('web')->logout();

    return inSchool($test->school, fn () => Application::where('inquiry_id', $inq->id)->firstOrFail());
}

function asOfficer($test)
{
    return $test->actingAs($test->officer, 'web')->withSession(['school_id' => $test->school->id]);
}

function guardianOf($test, Application $app): ?Guardian
{
    return inSchool($test->school, fn () => Guardian::where('family_id', $app->family_id)->first());
}

function inviteLink(Guardian $g): string
{
    $body = Message::withoutGlobalScopes()->where('idempotency_key', 'like', "portal-invite:{$g->id}:%")->latest('id')->value('body');
    preg_match('#https?://\S+/parent/s/\S+#', (string) $body, $m);

    return $m[0];
}

it('creates the guardian and sends the start invite when an inquiry is converted', function () {
    $g = guardianOf($this, convertedApp($this));

    expect($g->email)->toBe('mum@example.test')->and($g->password)->toBeNull()->and($g->portalStatus())->toBe('invited');
    expect(Message::withoutGlobalScopes()->where('idempotency_key', "portal-invite:{$g->id}:start")->count())->toBe(1);
});

it('sets the password from the invite link once, and signs the parent in', function () {
    $g = guardianOf($this, convertedApp($this));
    $link = inviteLink($g);

    $this->get($link)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Parent/Invite')->where('expired', false));
    $this->get(str_replace('guardian', 'x', $link).'0')->assertForbidden();
    $this->post($link, ['password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22'])->assertRedirect('/parent');
    $this->assertAuthenticated('parent');
    auth('parent')->logout();

    $this->post($link, ['password' => 'other-pass-3', 'password_confirmation' => 'other-pass-3'])->assertRedirect('/parent/login');
    expect(Hash::check('new-pass-22', guardianOf($this, inSchool($this->school, fn () => Application::latest('id')->first()))->password))->toBeTrue();
});

it('kills the old link after a newer invite or an email change', function () {
    $g = guardianOf($this, convertedApp($this));
    $link = inviteLink($g);
    inSchool($this->school, fn () => $g->update(['email' => 'fixed@example.test']));

    $this->post($link, ['password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22'])->assertSessionHasErrors('token');
    expect($g->fresh()->password ?? null)->toBeNull();
});

it('does not open a family to a stranger who typed its phone number', function () {
    $app = convertedApp($this, ['phone' => '0501112222']);
    $stranger = inquiryIn($this->school, ['phone' => '0501112222', 'email' => 'stranger@example.test', 'child_name' => 'Other Kid', 'parent_name' => 'Someone']);
    // The duplicate check may return the first lead: make the merged lead explicit.
    $stranger = inSchool($this->school, function () use ($stranger, $app) {
        $copy = $stranger->replicate();
        $copy->forceFill(['ref_no' => 'INQ-X-1', 'family_id' => $app->family_id, 'email' => 'stranger@example.test'])->save();

        return $copy;
    });

    asOfficer($this)->post('/inquiries/'.$stranger->id.'/portal-invite')->assertSessionHasErrors('portal');
    expect(Guardian::withoutGlobalScopes()->where('email', 'stranger@example.test')->exists())->toBeFalse();
});

it('refuses an email that belongs to another family, and needs the permission', function () {
    $app = convertedApp($this);
    $other = inquiryIn($this->school, ['email' => 'mum@example.test', 'child_name' => 'Zed Zed']);
    inSchool($this->school, function () use ($other) {
        $family = Family::create(['name' => 'Elsewhere']);
        $other->forceFill(['family_id' => $family->id, 'email' => 'mum@example.test'])->save();
    });
    asOfficer($this)->post('/inquiries/'.$other->id.'/portal-invite')->assertSessionHasErrors('portal');

    $teacher = staffIn($this->school, 'Teacher');
    $this->actingAs($teacher, 'web')->withSession(['school_id' => $this->school->id])
        ->post('/applications/'.$app->id.'/portal-invite')->assertForbidden();
});

it('sends one manual invite a day and returns 404 across schools', function () {
    $app = convertedApp($this);
    $g = guardianOf($this, $app);
    asOfficer($this)->post('/applications/'.$app->id.'/portal-invite');
    asOfficer($this)->post('/applications/'.$app->id.'/portal-invite');
    expect(Message::withoutGlobalScopes()->where('idempotency_key', 'like', "portal-invite:{$g->id}:manual:%")->count())->toBe(1);

    $b = makeSchool('portalb');
    [, , $student] = familyIn($b, 'Bee');
    $bApp = s1Application($b, $student);
    asOfficer($this)->post('/applications/'.$bApp->id.'/portal-invite')->assertNotFound();
    asOfficer($this)->post('/applications/'.$bApp->id.'/messages', ['body' => 'x'])->assertNotFound();

    $signed = \Illuminate\Support\Facades\URL::temporarySignedRoute('parent.invite.show', now()->addDay(), ['school' => 'portalb', 'guardian' => $g->id, 't' => 1]);
    auth('web')->logout();
    $this->get($signed)->assertNotFound();
});

it('submits without a saved draft, then refuses a second application', function () {
    [, $parent, $child] = familyIn($this->school, 'Wiz');
    $ids = inSchool($this->school, fn () => ['grade_id' => Grade::first()->id, 'campus_id' => Campus::first()->id]);

    $this->actingAs($parent, 'parent')->from("/parent/children/{$child->id}/apply")
        ->post("/parent/children/{$child->id}/draft", $ids)->assertRedirect("/parent/children/{$child->id}/apply");
    $this->post("/parent/children/{$child->id}/submit", $ids + ['answers' => []])->assertRedirect('/parent');
    expect(Application::withoutGlobalScopes()->where('student_id', $child->id)->value('stage'))->toBe('Application Submitted');
    $this->get("/parent/children/{$child->id}/apply")->assertSessionHasErrors('application');

    $b = makeSchool('portalc');
    $foreign = inSchool($b, fn () => Grade::first()->id);
    [, , $second] = familyIn($this->school, 'Two');
    $this->post("/parent/children/{$second->id}/draft", $ids)->assertNotFound();
    inSchool($this->school, fn () => $second->update(['family_id' => $parent->family_id]));
    $this->post("/parent/children/{$second->id}/draft", ['grade_id' => $foreign] + $ids)->assertNotFound();
});

it('adds a sibling to the parent family', function () {
    [, $parent] = familyIn($this->school, 'Sib');
    $this->actingAs($parent, 'parent')->post('/parent/children', ['first_name' => 'New', 'last_name' => 'Sib', 'date_of_birth' => '2020-01-01'])->assertRedirect();
    $child = Student::withoutGlobalScopes()->where('first_name', 'New')->first();
    expect($child->family_id)->toBe($parent->family_id)->and($child->school_id)->toBe($this->school->id);
    $this->post('/parent/children', ['first_name' => 'No'])->assertSessionHasErrors(['last_name', 'date_of_birth']);
});

it('keeps messages on the child application and hides referee mail from the parent', function () {
    $app = convertedApp($this);
    $g = guardianOf($this, $app);
    inSchool($this->school, fn () => \App\Services\Messaging::send('email', $app, 'referee@example.test', 'Reference request', 'secret referee link'));

    $this->actingAs($g, 'parent')->post('/parent/messages', ['body' => 'Hello'])->assertSessionHasErrors('application_id');
    $this->post('/parent/messages', ['application_id' => $app->id, 'body' => 'Hello'])->assertRedirect('/parent');
    auth('parent')->logout();
    asOfficer($this)->post('/applications/'.$app->id.'/messages', ['body' => 'Welcome'])->assertSessionHas('success');
    auth('web')->logout();

    $this->actingAs($g, 'parent')->get('/parent')->assertInertia(fn (AssertableInertia $p) => $p
        ->where('thread', fn ($t) => collect($t)->pluck('body')->all() === ['Hello', 'Welcome']));

    [, $stranger] = familyIn($this->school, 'Nosy');
    $this->actingAs($stranger, 'parent')->post('/parent/messages', ['application_id' => $app->id, 'body' => 'x'])->assertNotFound();
});

it('sends one reset link per school and resets only that school', function () {
    $b = makeSchool('portalr');
    [, $one] = familyIn($this->school, 'Same');
    [, $two] = familyIn($b, 'Same');
    inSchool($this->school, fn () => $one->update(['email' => 'same@example.test']));
    inSchool($b, fn () => $two->update(['email' => 'same@example.test']));
    $old = $one->fresh()->password;

    $this->post('/parent/forgot', ['email' => 'same@example.test']);
    $bodies = Message::withoutGlobalScopes()->where('to_address', 'same@example.test')->pluck('body')->implode("\n");
    preg_match('#/parent/s/portalr/reset/([A-Za-z0-9]{64})#', $bodies, $m);
    expect($bodies)->toContain('/parent/s/portal/reset/');

    $data = ['token' => $m[1], 'email' => 'same@example.test', 'password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22'];
    $this->post('/parent/s/portal/reset', $data)->assertSessionHasErrors('token');
    $this->post('/parent/s/portalr/reset', $data)->assertRedirect('/parent/login');
    expect(Guardian::withoutGlobalScopes()->find($one->id)->password)->toBe($old);
    expect(Hash::check('new-pass-22', Guardian::withoutGlobalScopes()->find($two->id)->password))->toBeTrue();
});

it('creates and links a guardian at SIS handoff, once, and backfills safely', function () {
    $school = s1School('hg', true);
    s1Year($school);
    $family = inSchool($school, fn () => Family::create(['name' => 'Hand', 'primary_email' => 'hand@example.test']));
    $child = s1Child($school, $family, 'Hana', 'Hand');
    $app = s1Application($school, $child);
    s1Enrol($school, $app);
    inSchool($school, function () use ($app) {
        $h = Handoff::where('application_id', $app->id)->first();
        if ($h->status !== 'done') {
            Handoffs::approve($h, null);
        }
        $g = Guardian::where('family_id', $app->family_id)->sole();
        expect(StudentGuardian::where('guardian_id', $g->id)->where('student_id', $app->student_id)->exists())->toBeTrue();
        expect(Message::where('idempotency_key', 'like', "portal-invite:{$g->id}:handoff:%")->count())->toBe(1);
    });

    $this->artisan('portal:link-guardians', ['--school' => 'hg'])->assertSuccessful();
    expect(Guardian::withoutGlobalScopes()->where('family_id', $family->id)->count())->toBe(1);
});
