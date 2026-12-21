<?php

use App\Models\PlatformAuditLog;
use App\Models\User;

it('filters the audit log by action and exports the same rows as CSV', function () {
    $admin = User::create(['name' => 'Operator', 'email' => 'op-audit@standardtouch.test', 'password' => bcrypt('x'), 'is_super_admin' => true]);
    PlatformAuditLog::create(['actor_id' => $admin->id, 'action' => 'sis.on', 'created_at' => now()]);
    PlatformAuditLog::create(['actor_id' => $admin->id, 'action' => 'crm.off', 'created_at' => now()]);

    $this->actingAs($admin)->getJson('/platform/audit?action=crm.off')->assertStatus(200);

    $csv = $this->actingAs($admin)->get('/platform/audit/export.csv?action=crm.off');
    $csv->assertOk();
    $body = $csv->streamedContent();
    expect($body)->toContain('crm.off')->not->toContain('sis.on');
});

it('refuses the audit screen to anyone who is not the super admin', function () {
    $staff = User::create(['name' => 'Staff', 'email' => 'staff-audit@standardtouch.test', 'password' => bcrypt('x')]);

    $this->actingAs($staff)->get('/platform/audit/export.csv')->assertStatus(403);
});
