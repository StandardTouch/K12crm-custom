<?php

use App\Services\TenantHealth;

it('flags a school with no staff accounts as needing attention', function () {
    $school = makeSchool('health-empty');

    $row = TenantHealth::forSchool($school);

    expect($row['status'])->toBe(TenantHealth::ATTENTION)
        ->and($row['reasons'])->toContain('No staff accounts are linked to this school.');
});

it('reports a staffed school with an administrator as ok', function () {
    $school = makeSchool('health-ok');
    staffIn($school, 'School administrator');

    $row = TenantHealth::forSchool($school);

    expect($row['status'])->toBe(TenantHealth::OK)
        ->and($row['reasons'])->toBe([]);
});

it('puts schools needing attention first in the list', function () {
    $ok = makeSchool('health-order-ok');
    staffIn($ok, 'School administrator');
    makeSchool('health-order-empty');

    $rows = TenantHealth::forSchools();

    expect($rows->first()['status'])->toBe(TenantHealth::ATTENTION);
});
