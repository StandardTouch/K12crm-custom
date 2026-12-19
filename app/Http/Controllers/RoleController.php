<?php

namespace App\Http\Controllers;

use App\Services\Activities;
use App\Services\CustomRoles;
use App\Support\Access;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

/** Settings > Roles: built-in roles to read, and custom roles a school builds from a permission matrix. */
class RoleController extends Controller
{
    public function index()
    {
        $this->must('roles.manage');

        return Inertia::render('Settings/Roles', [
            'roles' => CustomRoles::listing(),
            'permissions' => Access::allPermissions(),
            'canGrant' => auth('web')->user()->getAllPermissions()->pluck('name')->values(),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('roles.manage');
        $data = $request->validate([
            'name' => 'required|string|min:2|max:60',
            'permissions' => 'array|max:200',
            'permissions.*' => 'string',
        ]);
        $name = trim($data['name']);
        $this->checkName($name);

        try {
            $role = CustomRoles::create($name, $data['permissions'] ?? []);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['permissions' => $e->getMessage()]);
        }
        Activities::log(Tenant::school(), 'system', "Custom role created: {$name}");

        return $this->ok("Role {$role->name} created.");
    }

    public function update(Request $request, Role $role)
    {
        $this->must('roles.manage');
        $this->ownRole($role);
        abort_if(CustomRoles::isBuiltIn($role->name), 422, 'Built-in roles cannot be changed. Copy one to make your own.');

        $data = $request->validate([
            'name' => 'required|string|min:2|max:60',
            'permissions' => 'array|max:200',
            'permissions.*' => 'string',
        ]);
        $name = trim($data['name']);
        $this->checkName($name, $role->id);

        try {
            CustomRoles::update($role, $name, $data['permissions'] ?? []);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['permissions' => $e->getMessage()]);
        }
        Activities::log(Tenant::school(), 'system', "Custom role changed: {$name}");

        return $this->ok('Role saved.');
    }

    public function destroy(Role $role)
    {
        $this->must('roles.manage');
        $this->ownRole($role);
        abort_if(CustomRoles::isBuiltIn($role->name), 422, 'Built-in roles cannot be deleted.');
        abort_if($role->users()->exists(), 422, 'Move the people in this role to another role first.');

        $name = $role->name;
        $role->delete();
        Activities::log(Tenant::school(), 'system', "Custom role deleted: {$name}");

        return $this->ok('Role deleted.');
    }

    /** A role of another school is not found, not refused, so ids cannot be guessed across schools. */
    private function ownRole(Role $role): void
    {
        abort_unless((int) $role->school_id === (int) Tenant::id(), 404);
    }

    private function checkName(string $name, ?int $ignoreId = null): void
    {
        abort_if(CustomRoles::isBuiltIn($name), 422, 'That name is used by a built-in role.');
        $taken = Role::where('school_id', Tenant::id())->where('name', $name)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
        abort_if($taken, 422, 'A role with that name already exists.');
    }
}
