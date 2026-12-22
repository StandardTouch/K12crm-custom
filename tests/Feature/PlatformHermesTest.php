<?php

use App\Jobs\ProvisionHermesProfile;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->super = User::create(['name' => 'Root', 'email' => 'root@platform.test', 'password' => Str::random(20), 'is_super_admin' => true]);
    $this->url = "/platform/schools/{$this->school->id}/hermes";
});

it('saves the connection, never sends secrets back and audits field names only', function () {
    $this->actingAs($this->super)->post($this->url, ['base_url' => 'https://hermes.test', 'admin_key' => 'test-admin-key'])->assertSessionHasNoErrors();

    $page = $this->actingAs($this->super)->get($this->url)->assertOk();
    $page->assertInertia(fn ($p) => $p->component('Platform/Hermes')->where('admin_key_set', true)->missing('admin_key'));
    expect(json_encode($page->viewData('page')))->not->toContain('test-admin-key');
    expect(json_encode(PlatformAuditLog::where('action', 'hermes.saved')->first()->details))->toContain('admin_key')->not->toContain('test-admin-key');
});

it('queues provisioning only when AI is on', function () {
    Bus::fake();
    $this->actingAs($this->super)->post("{$this->url}/provision")->assertSessionHas('error');
    $this->school->update(['settings' => ['ai' => ['enabled' => true]]]);
    $this->actingAs($this->super)->post("{$this->url}/provision")->assertSessionHas('success');

    Bus::assertDispatched(ProvisionHermesProfile::class);
    expect(PlatformAuditLog::where('action', 'hermes.provision')->exists())->toBeTrue();
});

it('refuses a school administrator and gives 404 for an unknown school', function () {
    $admin = staffIn($this->school, 'School administrator');
    $this->actingAs($admin)->get($this->url)->assertForbidden();
    $this->actingAs($admin)->post($this->url, [])->assertForbidden();
    $this->actingAs($admin)->post("{$this->url}/provision")->assertForbidden();
    $this->actingAs($this->super)->get('/platform/schools/999999/hermes')->assertNotFound();
});
