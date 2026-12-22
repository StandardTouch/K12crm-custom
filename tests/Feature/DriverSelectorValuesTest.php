<?php

use App\Models\IntegrationSetting;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->post_ = fn (array $data) => $this->actingAs($this->admin)->withSession(['school_id' => $this->school->id])->post('/settings/integration', $data);
    $this->driver = fn (string $service) => inSchool($this->school, fn () => IntegrationSetting::where('service', $service)->value('driver'));
    $this->state = function (string $service) {
        $page = $this->actingAs($this->admin)->withSession(['school_id' => $this->school->id])->get('/settings/setup');

        return collect($page->viewData('page')['props']['integrationStatus'])->firstWhere('service', $service)['state'];
    };
});

it('rejects the old real value and unknown or retired services', function () {
    ($this->post_)(['service' => 'sms', 'driver' => 'real'])->assertSessionHasErrors('driver');
    ($this->post_)(['service' => 'bogus', 'driver' => 'null'])->assertSessionHasErrors('service');
    ($this->post_)(['service' => 'llm', 'driver' => 'null'])->assertSessionHasErrors('service');
    expect(($this->driver)('sms'))->toBeNull();
});

it('switches a service off and on the demo driver in a demo school', function () {
    ($this->post_)(['service' => 'sms', 'driver' => 'fake'])->assertSessionHasNoErrors();
    expect(($this->state)('sms'))->toBe('demo');
    ($this->post_)(['service' => 'sms', 'driver' => 'null']);
    expect(($this->driver)('sms'))->toBe('null')->and(($this->state)('sms'))->toBe('pending');
});

it('refuses the demo driver in a live school', function () {
    $this->school->forceFill(['is_demo' => false])->save();
    ($this->post_)(['service' => 'sms', 'driver' => 'fake'])->assertSessionHas('error');
    expect(($this->driver)('sms'))->toBeNull();
});

it('shows a provider saved through the channel form as connected', function () {
    $this->actingAs($this->admin)->withSession(['school_id' => $this->school->id])
        ->post('/settings/channel', ['service' => 'sms', 'driver' => 'unifonic', 'api_key' => 'test-key'])->assertSessionHasNoErrors();

    expect(($this->state)('sms'))->toBe('connected');
});

it('maps stored real rows to null in the data migration', function () {
    DB::table('integration_settings')->insert(['school_id' => $this->school->id, 'service' => 'sms', 'driver' => 'real']);
    (require database_path('migrations/2026_12_25_100100_map_real_integration_driver_to_null.php'))->up();

    expect(($this->driver)('sms'))->toBe('null');
});
