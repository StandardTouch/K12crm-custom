<?php

use App\Models\ContactPreference;
use App\Models\MarketingCampaign;
use App\Models\Message;
use App\Services\Broadcasts;
use App\Support\Tenant;

it('sends once per lead, skips opted-out and contactless leads, and reports the split', function () {
    $school = makeSchool('bcast');
    $user = staffIn($school, 'Marketing manager');
    Tenant::set($school);
    $campaign = MarketingCampaign::create(['name' => 'Spring', 'channel' => 'whatsapp', 'spend_minor' => 300000]);
    inquiryIn($school, ['phone' => '+966501000001', 'child_name' => 'A']);
    inquiryIn($school, ['phone' => '+966501000002', 'child_name' => 'B']);
    inquiryIn($school, ['phone' => '+966501000003', 'child_name' => 'C']);
    ContactPreference::create(['contact' => '+966501000002', 'channel' => 'all', 'kind' => 'opt_out']);
    \App\Models\Inquiry::where('child_name', 'C')->update(['phone' => null, 'email' => null, 'source' => 'meta-lead-ad']);
    \App\Models\Inquiry::whereIn('child_name', ['A', 'B'])->update(['source' => 'meta-lead-ad']);

    $first = Broadcasts::send($campaign, 'meta-lead-ad', 'Hi {parent}', $user->id);
    $again = Broadcasts::send($campaign, 'meta-lead-ad', 'Hi {parent}', $user->id);

    expect($first)->toMatchArray(['sent' => 1, 'skipped_opt_out' => 1, 'skipped_no_contact' => 1])
        ->and($again['sent'])->toBe(0)
        ->and(Message::where('idempotency_key', 'like', 'campaign:'.$campaign->id.':%')->count())->toBe(1);
});
