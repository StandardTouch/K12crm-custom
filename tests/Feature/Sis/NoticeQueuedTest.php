<?php

use App\Jobs\SendNotice;
use App\Support\Tenant;

it('queues a notice, sends it from the job and resumes a stuck one', function () {
    $school = makeSchool('noticeq');
    Tenant::set($school);
    $notice = \App\Models\Sis\Notice::create([
        'title' => 'T', 'body_en' => 'B', 'audience_type' => 'school', 'audience_ids' => [], 'recipients' => ['guardians'],
        'channels' => ['email'], 'status' => 'queued', 'is_demo' => false,
    ]);
    Tenant::clear();

    (new SendNotice($school->id, $notice->id))->handle();
    expect(Tenant::school())->toBeNull();
    Tenant::set($school);
    expect($notice->fresh()->status)->toBe('sent');

    $notice->update(['status' => 'sending']);
    $this->travel(1)->hours();
    expect(\App\Services\Sis\Notices::sendDue())->toBe(1)->and($notice->fresh()->status)->toBe('sent');
});
