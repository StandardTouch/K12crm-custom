<?php

use App\Models\CampaignBroadcast;
use App\Models\MarketingCampaign;
use App\Models\Message;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('queue');
    $this->user = staffIn($this->school, 'Marketing manager');
    $this->officer = staffIn($this->school, 'Admissions officer', 'off@queue.test');
    inquiryIn($this->school, ['phone' => '+966501000001'])->update(['source' => 'meta']);
    $this->campaign = inSchool($this->school, fn () => MarketingCampaign::create(['name' => 'Spring', 'channel' => 'whatsapp', 'spend_minor' => 0]));
    $this->session = ['school_id' => $this->school->id];
});

it('previews without sending, then sends now or on schedule', function () {
    $data = ['source' => 'meta', 'body' => 'Hi {parent}'];
    $this->actingAs($this->user)->withSession($this->session)->post('/marketing/'.$this->campaign->id.'/preview', $data)
        ->assertOk()->assertJson(['recipients' => 1, 'sample' => 'Hi Test Parent']);
    expect(Message::withoutGlobalScopes()->where('channel', 'whatsapp')->count())->toBe(0);

    $this->actingAs($this->user)->withSession($this->session)
        ->post('/marketing/'.$this->campaign->id.'/broadcast', $data + ['send_at' => now()->addDays(2)->format('Y-m-d H:i')]);
    Tenant::set($this->school);
    $row = CampaignBroadcast::first();
    expect($row->status)->toBe('scheduled')->and(Message::count())->toBe(0);

    Tenant::clear();
    $this->travel(3)->days();
    $this->artisan('marketing:send-broadcasts')->assertOk();
    Tenant::set($this->school);
    expect($row->fresh()->status)->toBe('done')->and($row->fresh()->sent)->toBe(1)->and(Message::count())->toBe(1);
});

it('cancels only scheduled rows, needs marketing.send and stays inside the school', function () {
    $row = inSchool($this->school, fn () => CampaignBroadcast::create([
        'marketing_campaign_id' => $this->campaign->id, 'source' => 'meta', 'body' => 'x', 'status' => 'scheduled', 'send_at' => now()->addDay(),
    ]));
    $this->actingAs($this->officer)->withSession($this->session)->post('/marketing/broadcasts/'.$row->id.'/cancel')->assertForbidden();

    $other = makeSchool('queueother');
    $foreign = inSchool($other, fn () => MarketingCampaign::create(['name' => 'F', 'channel' => 'sms', 'spend_minor' => 0]));
    $this->actingAs($this->user)->withSession($this->session)->post('/marketing/'.$foreign->id.'/preview', ['source' => 'meta', 'body' => 'x'])->assertNotFound();

    $this->actingAs($this->user)->withSession($this->session)->post('/marketing/broadcasts/'.$row->id.'/cancel')->assertRedirect();
    $this->actingAs($this->user)->withSession($this->session)->post('/marketing/broadcasts/'.$row->id.'/cancel')->assertStatus(422);
});

it('cancels a broadcast whose audience is gone', function () {
    $row = inSchool($this->school, fn () => CampaignBroadcast::create([
        'marketing_campaign_id' => $this->campaign->id, 'body' => 'x', 'status' => 'scheduled', 'send_at' => now(),
    ]));
    $this->artisan('marketing:send-broadcasts');

    expect(CampaignBroadcast::withoutGlobalScopes()->find($row->id)->note)->toBe('audience_missing')
        ->and(Message::withoutGlobalScopes()->where('channel', 'whatsapp')->count())->toBe(0);
});
