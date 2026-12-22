<?php

use App\Models\Campus;
use App\Models\EducationGroup;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\Inquiries;
use App\Support\Access;
use App\Support\Tenant;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Runs a callback in a school's context, then restores whatever school was set before. */
function inSchool(School $school, callable $fn)
{
    $previous = Tenant::school();
    Tenant::set($school);
    try {
        return $fn();
    } finally {
        Tenant::set($previous);
    }
}

/** A school with is_demo false (a real school). makeSchool() ends with Tenant::clear(), so this does not set the tenant. */
function makeLiveSchool(string $slug): School
{
    $school = makeSchool($slug);
    $school->forceFill(['is_demo' => false])->save();

    return $school->fresh();
}

/** Creates a school with roles, one campus and one grade, and returns it. */
function makeSchool(string $slug): School
{
    foreach (Access::allPermissions() as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
    $group = EducationGroup::firstOrCreate(['name' => 'Test group'], ['is_demo' => true]);
    $school = School::create([
        'education_group_id' => $group->id, 'name' => ucfirst($slug).' School', 'slug' => $slug, 'city' => 'Dubai',
        'country' => 'AE', 'currency' => 'AED', 'vat_basis_points' => 500, 'timezone' => 'Asia/Dubai',
        'default_locale' => 'en', 'theme' => 'standard', 'is_demo' => true, 'settings' => ['setup' => []],
    ]);

    Tenant::set($school);
    app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
    foreach (array_keys(Access::ROLES) as $roleName) {
        $role = Role::create(['name' => $roleName, 'guard_name' => 'web', 'school_id' => $school->id]);
        $role->syncPermissions(Access::expand(Access::ROLES[$roleName]));
    }
    Campus::create(['name' => 'Main', 'is_demo' => true]);
    Grade::create(['name' => 'Grade 3', 'sort_order' => 3, 'min_age' => 8, 'max_age' => 9]);
    Tenant::clear();
    app(PermissionRegistrar::class)->setPermissionsTeamId(null);

    return $school;
}

/** Creates a staff user for a school with the given role. */
function staffIn(School $school, string $role, string $email = null): User
{
    Tenant::set($school);
    app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
    $user = User::create([
        'name' => $role, 'email' => $email ?? str_replace(' ', '-', strtolower($role)).'@'.$school->slug.'.test',
        'password' => Hash::make('secret'),
    ]);
    $user->schools()->attach($school->id);
    $user->assignRole(Role::where('name', $role)->where('school_id', $school->id)->first());
    Tenant::clear();
    app(PermissionRegistrar::class)->setPermissionsTeamId(null);

    return $user;
}

/** Makes a family with one parent login and one child, inside the school. */
function familyIn(School $school, string $surname = 'Test'): array
{
    return inSchool($school, fn () => _familyIn($school, $surname));
}

function _familyIn(School $school, string $surname): array
{
    $family = Family::create(['name' => 'Parent '.$surname, 'primary_phone' => '0501'.random_int(100000, 999999), 'primary_email' => strtolower($surname).random_int(1, 99999).'@example.test']);
    $guardian = Guardian::create([
        'family_id' => $family->id, 'name' => 'Parent '.$surname, 'email' => $family->primary_email,
        'password' => Hash::make('secret'), 'is_primary' => true,
    ]);
    $student = Student::create([
        'family_id' => $family->id, 'first_name' => 'Child', 'last_name' => $surname, 'date_of_birth' => '2018-05-01',
    ]);

    return [$family, $guardian, $student];
}

/** Creates an inquiry through the real service and returns it. */
function inquiryIn(School $school, array $overrides = []): \App\Models\Inquiry
{
    return inSchool($school, function () use ($overrides) {
        $result = Inquiries::create(array_merge([
            'parent_name' => 'Test Parent', 'child_name' => 'Test Child', 'phone' => '0509'.random_int(100000, 999999), 'language' => 'en',
        ], $overrides), 'website');

        return $result['inquiry'];
    });
}

/**
 * A school with one family and one unpaid invoice (currency and total as asked).
 * Returns [school, parent guardian, invoice]. The school is left as the current tenant.
 */
function payInvoiceFor(string $slug, string $currency = 'AED', int $total = 10500, bool $demo = true): array
{
    $school = makeSchool($slug);
    if ($currency === 'OMR') {
        $school->update(['currency' => 'OMR', 'country' => 'OM']);
    }
    if (! $demo) {
        $school->update(['is_demo' => false]);
    }
    [$family, $parent, $student] = familyIn($school, 'Pay'.random_int(1, 99999));
    Tenant::set($school);
    $app = \App\Models\Application::create([
        'ref_no' => 'APP-PI-'.random_int(1, 999999), 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id,
        'academic_year' => 2027, 'stage' => 'Payment Pending',
    ]);
    $invoice = \App\Models\Invoice::create([
        'application_id' => $app->id, 'number' => 'INV-PI-'.random_int(1, 999999), 'currency' => $currency,
        'subtotal_minor' => $total, 'vat_minor' => 0, 'total_minor' => $total, 'status' => 'Unpaid',
    ]);

    return [$school, $parent, $invoice];
}

/** Sets the school's card driver (fake, hyperpay or null) inside the school's own context. */
function setPaymentDriver(School $school, string $driver, array $config = []): void
{
    inSchool($school, fn () => \App\Models\IntegrationSetting::updateOrCreate(
        ['service' => 'payments'], ['driver' => $driver, 'config' => $config]
    ));
}

/**
 * A school with staff, one family and one application, and a fee item when $fee > 0.
 * Returns an object: school, admin, session, family, guardian, app. No tenant is left set.
 */
function ledgerFixture(string $slug, int $fee = 100000): object
{
    $school = makeSchool($slug);
    $admin = staffIn($school, 'School administrator');
    [$family, $guardian, $student] = familyIn($school, 'Led'.random_int(1, 99999));
    $app = inSchool($school, function () use ($family, $student, $fee) {
        if ($fee > 0) {
            \App\Models\FeeItem::create(['name' => 'Tuition', 'amount_minor' => $fee]);
        }

        return \App\Models\Application::create([
            'ref_no' => 'APP-L-'.random_int(1, 999999), 'student_id' => $student->id, 'family_id' => $family->id,
            'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id,
            'academic_year' => '2027', 'stage' => 'Offer Sent',
        ]);
    });

    return (object) ['school' => $school, 'admin' => $admin, 'session' => ['school_id' => $school->id],
        'family' => $family, 'guardian' => $guardian, 'app' => $app];
}

/** Creates an application at the given stage through real models and returns it. */
function applicationIn(School $school, string $stage = 'Application Started', array $overrides = []): \App\Models\Application
{
    return inSchool($school, function () use ($school, $stage, $overrides) {
        [$family, , $student] = _familyIn($school, 'App'.random_int(1, 99999));

        return \App\Models\Application::create(array_merge([
            'ref_no' => 'APP-'.uniqid(), 'student_id' => $student->id, 'family_id' => $family->id,
            'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id,
            'academic_year' => 2027, 'stage' => $stage,
        ], $overrides));
    });
}
