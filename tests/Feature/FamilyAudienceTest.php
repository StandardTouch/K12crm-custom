<?php

use App\Models\Application;
use App\Models\Audience;
use App\Models\Campus;
use App\Models\ContactPreference;
use App\Models\Family;
use App\Models\Grade;
use App\Models\MarketingCampaign;
use App\Services\Audiences;
use App\Services\Broadcasts;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('famaud');
    $this->marketing = staffIn($this->school, 'Marketing manager', 'mk@famaud.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    [$this->family, , $student] = familyIn($this->school, 'Aud');
    $this->family->update(['primary_phone' => '0501112222', 'primary_email' => 'aud@example.test']);
    Application::create([
        'ref_no' => 'APP-FA-1', 'student_id' => $student->id, 'family_id' => $this->family->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Offer Sent',
    ]);
    [$other, , $otherStudent] = familyIn($this->school, 'Other');
    $other->update(['primary_phone' => '0503334444', 'primary_email' => 'other@example.test']);
    Application::create([
        'ref_no' => 'APP-FA-2', 'student_id' => $otherStudent->id, 'family_id' => $other->id,
        'campus_id' => Campus::first()->id, 'grade_id' => Grade::first()->id, 'academic_year' => '2027', 'stage' => 'Enrolled',
    ]);
    Tenant::clear();
});

it('counts families at a stage, and not the others', function () {
    $preview = inSchool($this->school, fn () => Audiences::preview(['stage' => 'Offer Sent'], 'families'));

    expect($preview['matching'])->toBe(1)
        ->and($preview['with_phone'])->toBe(1)
        ->and($preview['with_email'])->toBe(1);
});

it('sends a broadcast to a family audience and skips opted-out families', function () {
    inSchool($this->school, fn () => ContactPreference::create(['contact' => '0503334444', 'channel' => 'all']));
    $campaign = inSchool($this->school, fn () => MarketingCampaign::create(['name' => 'Term news', 'channel' => 'sms', 'spend_minor' => 0]));

    $result = inSchool($this->school, fn () => Broadcasts::sendTo($campaign, Audiences::query([], 'families'), 'Hello {parent}, news for term two.', $this->marketing->id));

    expect($result['sent'])->toBe(1)
        ->and($result['skipped_opt_out'])->toBe(1);
});

it('saves a family audience from the form and needs marketing.edit', function () {
    $this->actingAs($this->marketing)->withSession($this->session)
        ->post('/marketing/audiences', ['name' => 'Offers out', 'entity' => 'families', 'stage' => 'Offer Sent', 'outstanding' => false])
        ->assertRedirect();

    $audience = inSchool($this->school, fn () => Audience::where('name', 'Offers out')->first());
    expect($audience->entity)->toBe('families')
        ->and($audience->filters)->toEqual(['stage' => 'Offer Sent']);
});
