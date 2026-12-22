<?php

use App\Models\Application;
use App\Models\ApplicationStatusHistory;
use App\Models\Message;
use App\Services\AdmissionStages;
use App\Services\MessageTemplates;
use App\Services\Pipeline;
use App\Services\Tickets;
use App\Support\Tenant;

function parentMessageApp(string $slug, string $language): array
{
    $school = makeSchool($slug);
    [$family, , $student] = familyIn($school);
    Tenant::set($school);
    $family->update(['preferred_language' => $language]);
    $app = Application::create([
        'ref_no' => 'APP-'.$slug, 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id,
        'academic_year' => 2027, 'stage' => 'Application Submitted',
    ]);

    return [$school, $family, $app->fresh()];
}

it('writes stage updates in the family language and only for parent-facing stages', function () {
    [, , $app] = parentMessageApp('stagear', 'ar');

    Pipeline::move($app, 'Under Review', null, null, true);
    expect(Message::count())->toBe(0);

    AdmissionStages::all()->firstWhere('key', 'Under Review')->update(['notify_parent' => true, 'label_ar' => 'قيد المراجعة']);
    $history = ApplicationStatusHistory::latest('id')->first();
    $message = Pipeline::notifyParent($app, 'Under Review', $history->id, null);

    expect($message->subject)->toBe('تحديث الطلب: قيد المراجعة')
        ->and($message->body)->not->toContain('Dear')
        ->and(Pipeline::notifyParent($app, 'Under Review', $history->id, null))->toBeNull()
        ->and(Pipeline::notifyParent($app, 'Under Review', $history->id + 1, null))->not->toBeNull();
});

it('uses the rejection wording and never the raw stage name', function () {
    [, , $app] = parentMessageApp('reject', 'en');
    AdmissionStages::all()->firstWhere('key', 'Rejected')->update(['notify_parent' => true]);

    $message = Pipeline::notifyParent($app, 'Rejected', 1, null);

    expect($message->body)->toContain('not able to offer a place')->not->toContain('Rejected');
});

it('emails the family when staff reply to their ticket', function () {
    [$school, $family] = parentMessageApp('ticketmail', 'ar');
    $user = staffIn($school, 'School administrator');
    Tenant::set($school);
    $ticket = Tickets::open(['subject' => 'Fees', 'body' => 'Question'], 'portal', $family->id);

    Tickets::staffReply($ticket, 'Here is the answer', $user->id);

    $message = Message::where('channel', 'email')->latest('id')->first();
    expect($message->to_address)->toBe($family->primary_email)
        ->and($message->subject)->toContain('رد على طلبكم')
        ->and($message->body)->toContain('Here is the answer');
});

it('has English and Arabic wording for every new template and keeps edits', function () {
    $school = makeSchool('tpl');
    Tenant::set($school);
    MessageTemplates::ensureDefaults();
    foreach (MessageTemplates::DEFAULTS as $key => $def) {
        if ($key !== 'appointment.reminder') {
            expect(array_keys($def['languages']))->toContain('en', 'ar');
        }
    }
    MessageTemplates::find('admissions.inquiry.ack', 'ar')->update(['subject' => 'خاص']);
    MessageTemplates::ensureDefaults();

    expect(MessageTemplates::render('admissions.inquiry.ack', [], ['ar'])['subject'])->toBe('خاص');
});

it('sends no acknowledgement to a phone-only lead', function () {
    $school = makeSchool('phoneonly');
    inquiryIn($school);
    Tenant::set($school);

    expect(Message::where('channel', 'email')->count())->toBe(0);
});

it('emails the family when an admission is approved, by default', function () {
    [, $family, $app] = parentMessageApp('approved', 'en');

    Pipeline::notifyParent($app, 'Admission Approved', 1, null);

    expect(Message::where('to_address', $family->primary_email)->count())->toBe(1);
});

it('switches approval emails on for schools that never changed the stage', function () {
    parentMessageApp('untouched', 'en');
    $edited = makeSchool('edited');
    $row = fn () => \Illuminate\Support\Facades\DB::table('admission_stages')->where('key', 'Admission Approved');
    Tenant::set(makeSchool('fresh'));
    AdmissionStages::all();
    Tenant::set($edited);
    AdmissionStages::all();
    $row()->update(['notify_parent' => false, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
    $row()->where('school_id', $edited->id)->update(['updated_at' => '2026-02-01 00:00:00']);

    (require database_path('migrations/2026_12_27_100000_notify_parents_on_admission_approved.php'))->up();

    expect((bool) $row()->where('school_id', $edited->id)->value('notify_parent'))->toBeFalse()
        ->and($row()->where('school_id', '!=', $edited->id)->where('notify_parent', false)->count())->toBe(0);
});
