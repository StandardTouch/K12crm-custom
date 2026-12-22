<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\AuditLog;

it('lets a registrar retry but not issue keys or change retention', function () {
    $school = s1School('syncp', true);
    $registrar = staffIn($school, 'Registrar');
    $as = fn () => $this->actingAs($registrar)->withSession(['school_id' => $school->id]);

    $as()->post('/sis/sync/keys', ['name' => 'k'])->assertForbidden();
    $as()->post('/sis/sync/retention', ['years' => 5])->assertForbidden();
});

it('needs confirm_lower to lower retention and audits the change', function () {
    $school = s1School('syncp2', true);
    $admin = staffIn($school, 'School administrator');
    $as = fn () => $this->actingAs($admin)->withSession(['school_id' => $school->id]);

    $as()->post('/sis/sync/retention', ['years' => 3])->assertSessionHasErrors('years');
    expect(inSchool($school, fn () => (int) $school->fresh()->setting('sis.retention_years', 7)))->toBe(7);

    $as()->post('/sis/sync/retention', ['years' => 3, 'confirm_lower' => true])->assertSessionHasNoErrors();
    expect((int) $school->fresh()->setting('sis.retention_years', 7))->toBe(3);
    expect(AuditLog::withoutGlobalScopes()->where('action', 'retention.change')->exists())->toBeTrue();
});
