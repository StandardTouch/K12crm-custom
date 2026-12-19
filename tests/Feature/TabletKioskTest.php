<?php

use App\Models\MarketingCampaign;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('kiosk-pwa');
    Tenant::set($this->school);
    $this->event = inSchool($this->school, fn () => MarketingCampaign::create([
        'name' => 'Dubai Education Fair', 'type' => 'event', 'event_code' => 'fair26', 'channel' => 'walk-in', 'spend_minor' => 0,
    ]));
    Tenant::clear();
});

afterEach(fn () => Tenant::clear());

it('gives the tablet an install manifest that opens the kiosk full screen', function () {
    $response = $this->get('/s/kiosk-pwa/event/fair26/manifest.webmanifest');

    $response->assertOk();
    expect($response->json())
        ->display->toBe('fullscreen')
        ->start_url->toBe('/s/kiosk-pwa/event/fair26')
        ->name->toContain('Dubai Education Fair');
});

it('refuses a manifest for an event that is closed or unknown', function () {
    $this->get('/s/kiosk-pwa/event/nope/manifest.webmanifest')->assertNotFound();
});

it('ships the service worker that caches the kiosk files', function () {
    $path = public_path('sw.js');
    expect(file_exists($path))->toBeTrue()
        ->and(file_get_contents($path))->toContain('/build/')
        ->and(file_get_contents($path))->toContain('KIOSK_PAGE');
});
