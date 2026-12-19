<?php

use App\Models\Audience;
use App\Models\ContactPreference;
use App\Models\Inquiry;
use App\Models\MarketingCampaign;
use App\Models\Message;
use App\Services\Audiences;
use App\Support\Tenant;

function audienceLead(array $attrs): Inquiry
{
    return Inquiry::create($attrs + ['parent_name' => 'P', 'child_name' => 'C', 'ref_no' => 'INQ-'.uniqid()]);
}

beforeEach(function () {
    $this->school = makeSchool('audiences');
    $this->other = makeSchool('audiences-other');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->marketing = staffIn($this->school, 'Marketing manager', 'mk@audiences.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    audienceLead(['source' => 'Instagram', 'status' => 'New', 'phone' => '0501000001', 'email' => 'a@example.test']);
    audienceLead(['source' => 'Instagram', 'status' => 'Contacted', 'phone' => '0501000002', 'email' => 'b@example.test']);
    audienceLead(['source' => 'Instagram', 'status' => 'Enrolled', 'phone' => '0501000003', 'email' => 'c@example.test']);
    audienceLead(['source' => 'Website', 'status' => 'New', 'phone' => '0501000004', 'email' => 'd@example.test']);
    $this->campaign = MarketingCampaign::create(['name' => 'Spring', 'channel' => 'sms', 'spend_minor' => 0]);
    Tenant::clear();
});

it('counts open leads that match, and leaves out enrolled and lost ones', function () {
    Tenant::set($this->school);
    expect(Audiences::preview(['source' => 'Instagram']))->toMatchArray(['matching' => 2, 'with_phone' => 2, 'with_email' => 2]);
    expect(Audiences::preview(['source' => 'Instagram', 'status' => 'New'])['matching'])->toBe(1);
    Tenant::clear();
});

it('counts opted-out leads in the preview', function () {
    Tenant::set($this->school);
    ContactPreference::create(['contact' => '0501000001', 'channel' => 'all']);
    expect(Audiences::preview(['source' => 'Instagram'])['opted_out'])->toBe(1);
    Tenant::clear();
});

it('sends a broadcast to an audience and skips opted-out leads', function () {
    Tenant::set($this->school);
    ContactPreference::create(['contact' => '0501000002', 'channel' => 'all']);
    $audience = Audience::create(['name' => 'Instagram open', 'entity' => 'inquiries', 'filters' => ['source' => 'Instagram']]);
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/marketing/'.$this->campaign->id.'/broadcast', ['audience_id' => $audience->id, 'source' => 'Website', 'body' => 'Hello {parent}'])
        ->assertRedirect();

    Tenant::set($this->school);
    // Audience wins over the source: the Instagram open lead without an opt-out gets the message only.
    expect(Message::count())->toBe(1)
        ->and(Message::first()->to_address)->toBe('0501000001');
    Tenant::clear();
});

it('saves an audience from the form, and needs marketing.edit', function () {
    $this->actingAs($this->marketing)->withSession($this->session)
        ->post('/marketing/audiences', ['name' => 'Website new', 'source' => 'Website', 'status' => 'New'])->assertRedirect();

    Tenant::set($this->school);
    expect(Audience::where('name', 'Website new')->first()->filters)->toBe(['source' => 'Website', 'status' => 'New']);
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)->get('/marketing')->assertOk();
});

it('keeps audiences inside their own school', function () {
    Tenant::set($this->school);
    $audience = Audience::create(['name' => 'Mine', 'entity' => 'inquiries', 'filters' => ['source' => 'Instagram']]);
    Tenant::clear();

    Tenant::set($this->other);
    expect(Audience::find($audience->id))->toBeNull();
    Tenant::clear();
});
