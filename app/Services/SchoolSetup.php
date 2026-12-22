<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\DocumentType;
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
            'is_demo' => (bool) $group->is_demo || (bool) ($data['is_demo'] ?? false),
            'settings' => ['setup' => []],
        ]);

        BuiltInRoles::sync($school);

        $previous = Tenant::school();
        Tenant::set($school);
        app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
        try {
            Campus::create(['name' => $data['city'] ?: __('schools.main_campus'), 'address' => $data['city'] ?? null, 'is_demo' => false]);

            $names = ['KG1', 'KG2'];
            for ($g = 1; $g <= 12; $g++) {
                $names[] = 'Grade '.$g;
            }
            foreach ($names as $i => $name) {
                $minAge = $i < 2 ? 3 + $i : 5 + ($i - 2);
                Grade::create(['name' => $name, 'sort_order' => $i + 1, 'min_age' => $minAge, 'max_age' => $minAge + 1]);
            }

            self::seedDocumentTypes($school);

            // Every integration starts as "Not set up" (null driver), so nothing sends until it is configured.
            // Demo schools get the demo driver for messaging, chosen explicitly: 'null' never falls back to it.
            IntegrationSetting::insert(collect(\App\Http\Controllers\SettingsController::WIZARD_SERVICES)
                ->map(fn ($s) => ['school_id' => $school->id, 'service' => $s, 'driver' => $school->is_demo && in_array($s, ['whatsapp', 'email', 'sms'], true) ? 'fake' : 'null', 'created_at' => now(), 'updated_at' => now()])->all());

            $creator->schools()->attach($school->id);
            $creator->assignRole(Role::where('name', 'School administrator')->where('school_id', $school->id)->first());
        } finally {
            Tenant::set($previous);
            app(PermissionRegistrar::class)->setPermissionsTeamId($previous?->id);
        }

        // Sets its own team. Covers every way a school is created.
        GroupAdmins::syncSchool($school);

        return $school;
    }

    /** Adds the country's document types that are missing. The current tenant must be $school. */
    public static function seedDocumentTypes(School $school): int
    {
        $created = 0;
        foreach (Countries::documents($school->country) as $d) {
            $type = DocumentType::firstOrCreate(
                ['name' => Countries::documentLabel($d['key'], $school->country, $school->default_locale)],
                ['is_confidential' => (bool) $d['confidential'], 'requires_expiry' => (bool) $d['expiry']],
            );
            $created += $type->wasRecentlyCreated ? 1 : 0;
        }

        return $created;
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
