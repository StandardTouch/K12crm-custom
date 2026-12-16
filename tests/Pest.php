<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Support\Tenant;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, RefreshDatabase::class)->in('Feature', 'Unit');

beforeEach(function () {
    Tenant::clear();
    app(PermissionRegistrar::class)->setPermissionsTeamId(null);
});
