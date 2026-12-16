<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\EducationGroup;
use App\Models\Grade;
use App\Models\IntegrationSetting;
use App\Models\School;
use App\Models\User;
use App\Support\Access;
use App\Support\Countries;
use App\Support\Tenant;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Creates a school in an education group with its roles, one campus, grades and switched-off integrations. */
class SchoolSetup
{
    /**
     * @param  array{name: string, country: string, city: ?string}  $data
     */
    public static function create(array $data, EducationGroup $group, User $creator): School
    {
        $preset = Countries::preset($data['country']);

        $school = School::create([
            'education_group_id' => $group->id,
            'name' => $data['name'],
            'slug' => self::uniqueSlug($data['name']),
            'city' => $data['city'] ?? null,
            'country' => $preset['country'],
            'currency' => $data['currency'] ?? $preset['currency'],
            'vat_basis_points' => $data['vat_basis_points'] ?? $preset['vat'],
            'timezone' => $data['timezone'] ?? $preset['timezone'],
            'default_locale' => $data['default_locale'] ?? $preset['locale'],
            'theme' => 'standard',
            'is_demo' => false,
            'settings' => ['setup' => []],
        ]);

        foreach (Access::allPermissions() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $previous = Tenant::school();
        Tenant::set($school);
        app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
        try {
            foreach (Access::ROLES as $roleName => $abilities) {
                $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web', 'school_id' => $school->id]);
                $role->syncPermissions(Access::expand($abilities));
            }

            Campus::create(['name' => $data['city'] ?: __('schools.main_campus'), 'address' => $data['city'] ?? null, 'is_demo' => false]);

            $names = ['KG1', 'KG2'];
            for ($g = 1; $g <= 12; $g++) {
                $names[] = 'Grade '.$g;
            }
            foreach ($names as $i => $name) {
                $minAge = $i < 2 ? 3 + $i : 5 + ($i - 2);
                Grade::create(['name' => $name, 'sort_order' => $i + 1, 'min_age' => $minAge, 'max_age' => $minAge + 1]);
            }

            // Every integration starts as "Not set up" (null driver), so nothing sends until it is configured.
            IntegrationSetting::insert(collect(['whatsapp', 'telephony', 'sms', 'email', 'payments', 'lead_sources', 'calendar', 'sis', 'llm'])
                ->map(fn ($s) => ['school_id' => $school->id, 'service' => $s, 'driver' => 'null', 'created_at' => now(), 'updated_at' => now()])->all());

            $creator->schools()->attach($school->id);
            $creator->assignRole(Role::where('name', 'School administrator')->where('school_id', $school->id)->first());
        } finally {
            Tenant::set($previous);
            app(PermissionRegistrar::class)->setPermissionsTeamId($previous?->id);
        }

        \App\Jobs\ProvisionHermesProfile::dispatch($school->id)->afterCommit();

        return $school;
    }

    private static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'school';
        $slug = $base;
        $n = 2;
        while (School::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
