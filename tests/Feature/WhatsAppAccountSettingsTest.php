<?php

use App\Models\IntegrationSetting;
use App\Services\Channels\Channels;
use App\Services\Channels\FakeChannel;
use App\Services\Channels\UnifonicWhatsApp;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('wa-acct');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->session = ['school_id' => $this->school->id];
    Tenant::set($this->school);
});

afterEach(fn () => Tenant::clear());

it('keeps each school\'s WhatsApp account empty until its admin saves one', function () {
    expect(Channels::for('whatsapp'))->toBeInstanceOf(FakeChannel::class);
});

it('saves a Unifonic WhatsApp account from the settings page, for this school only', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/channel', [
            'service' => 'whatsapp', 'driver' => 'unifonic',
            'app_sid' => 'wa-app-sid', 'sender' => '966500000000', 'endpoint' => 'https://api.example.test/wa',
        ])->assertRedirect();

    expect(Channels::for('whatsapp'))->toBeInstanceOf(UnifonicWhatsApp::class);
    $raw = \DB::table('integration_settings')->where('service', 'whatsapp')->value('config');
    expect($raw)->not->toContain('wa-app-sid');
});

it('saves a Twilio sender that is a phone number, which the email rule would refuse', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/settings/channel', [
            'service' => 'whatsapp', 'driver' => 'twilio', 'account_sid' => 'AC123', 'auth_token' => 'tok', 'sender' => '+14155550123',
        ])->assertRedirect()->assertSessionHasNoErrors();

    $setting = IntegrationSetting::where('service', 'whatsapp')->first();
    expect($setting->config['sender'])->toBe('+14155550123');
});
