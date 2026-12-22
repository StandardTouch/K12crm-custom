<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\User;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The staff of the current school: listing them, changing their roles and campuses, and turning access off or on.
 * Nobody gives, removes or turns off access they do not hold themselves, and the last active School administrator stays.
 * Super admins are not school staff.
 */
class StaffMembers
{
    private const PORTAL_ROLES = ['Parent', 'Student'];

    /** User ids of the active staff of a school, as a query. */
    public static function activeUserIds(int $schoolId): Builder
    {
        return DB::table('school_user')
            ->join('users', 'users.id', '=', 'school_user.user_id')
            ->where('school_user.school_id', $schoolId)
            ->where('school_user.active', true)
            ->where('users.is_super_admin', false)
            ->select('school_user.user_id');
    }

    /** Every member of the current school, deactivated ones included. */
    public static function listing(): array
    {
        $sid = Tenant::id();

        return User::query()
            ->join('school_user', 'school_user.user_id', '=', 'users.id')
            ->where('school_user.school_id', $sid)
            ->where('users.is_super_admin', false)
            ->select('users.*', 'school_user.active as member_active', 'school_user.deactivated_at as member_deactivated_at')
            ->orderBy('users.name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'roles' => $u->getRoleNames()->values()->all(),
                'role_ids' => $u->roles->pluck('id')->values()->all(),
                'campus_ids' => DB::table('campus_user')->where('school_id', $sid)->where('user_id', $u->id)->pluck('campus_id')->all(),
                'active' => (bool) $u->member_active,
                'deactivated_at' => $u->member_deactivated_at ? Carbon::parse($u->member_deactivated_at)->format('Y-m-d') : null,
                'last_login' => $u->last_login_at?->format('Y-m-d H:i'),
                'is_self' => $u->id === auth('web')->id(),
            ])
            ->values()->all();
    }

    /** Roles of the current school that staff can be given. */
    public static function assignableRoles(): array
    {
        return Role::where('school_id', Tenant::id())
            ->whereNotIn('name', self::PORTAL_ROLES)
            ->orderBy('name')->get()
            ->map(fn (Role $r) => ['id' => $r->id, 'name' => $r->name, 'builtin' => CustomRoles::isBuiltIn($r->name)])
            ->values()->all();
    }

    /** A member of the current school. Another school's user, or a super admin, is not found. */
    public static function member(int $userId): User
    {
        return User::where('is_super_admin', false)
            ->whereHas('allSchools', fn ($q) => $q->where('schools.id', Tenant::id()))
            ->findOrFail($userId);
    }

    public static function resolveRoles(array $ids): Collection
    {
        $roles = Role::where('school_id', Tenant::id())->whereIn('id', $ids)->whereNotIn('name', self::PORTAL_ROLES)->get();
        if ($roles->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['role_ids' => __('staff.unknownRole')]);
        }

        return $roles;
    }

    public static function assertCampuses(array $ids): void
    {
        $ids = array_unique(array_map('intval', $ids));
        // The Campus global scope keeps this to the current school.
        if (Campus::whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['campus_ids' => __('staff.invalidCampus')]);
        }
    }

    public static function assertCanGrant(User $actor, iterable $roles, string $key = 'role_ids'): void
    {
        foreach ($roles as $role) {
            foreach ($role->permissions->pluck('name') as $permission) {
                if (! $actor->can($permission)) {
                    throw ValidationException::withMessages([$key => __('staff.cannotGrantRole', ['role' => $role->name])]);
                }
            }
        }
    }

    public static function assertNotLastAdmin(User $target): void
    {
        if (! $target->hasRole('School administrator')) {
            return;
        }
        $other = User::whereIn('id', self::activeUserIds(Tenant::id()))
            ->where('id', '!=', $target->id)
            ->role('School administrator')
            ->exists();
        if (! $other) {
            throw ValidationException::withMessages(['user' => __('staff.lastAdmin')]);
        }
    }

    public static function setRoles(User $target, array $roleIds, User $actor): void
    {
        if ($target->id === $actor->id) {
            throw ValidationException::withMessages(['role_ids' => __('staff.cannotEditSelf')]);
        }

        DB::transaction(function () use ($target, $roleIds, $actor) {
            $new = self::resolveRoles($roleIds);
            $old = $target->roles()->get();
            self::assertCanGrant($actor, $new->merge($old)->unique('id'));
            if ($old->contains('name', 'School administrator') && ! $new->contains('name', 'School administrator')) {
                self::assertNotLastAdmin($target);
            }

            $registrar = app(PermissionRegistrar::class);
            $registrar->setPermissionsTeamId(Tenant::id());
            $target->unsetRelation('roles');
            $target->syncRoles($new); // only detaches roles of the current team
            $registrar->forgetCachedPermissions();

            Activities::log(Tenant::school(), 'staff', "Roles for {$target->name} changed from [".$old->pluck('name')->join(', ').'] to ['.$new->pluck('name')->join(', ').']');
        });
    }

    public static function setCampuses(User $target, array $campusIds): void
    {
        self::assertCampuses($campusIds);
        $schoolId = Tenant::id();

        DB::table('campus_user')->where('school_id', $schoolId)->where('user_id', $target->id)->delete();
        foreach (array_unique(array_map('intval', $campusIds)) as $campusId) {
            DB::table('campus_user')->insert([
                'school_id' => $schoolId, 'campus_id' => $campusId, 'user_id' => $target->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public static function deactivate(User $target, User $actor, ?string $reason): void
    {
        if ($target->id === $actor->id) {
            throw ValidationException::withMessages(['user' => __('staff.cannotEditSelf')]);
        }

        DB::transaction(function () use ($target, $actor, $reason) {
            self::assertCanGrant($actor, $target->roles()->get(), 'user');
            self::assertNotLastAdmin($target);

            DB::table('school_user')->where('school_id', Tenant::id())->where('user_id', $target->id)
                ->update(['active' => false, 'deactivated_at' => now(), 'deactivated_by' => $actor->id, 'updated_at' => now()]);

            Activities::log(Tenant::school(), 'staff', "Access for {$target->name} changed from active to inactive. Reason: ".($reason ?: '-'));
        });
    }

    public static function reactivate(User $target, User $actor): void
    {
        DB::transaction(function () use ($target, $actor) {
            self::assertCanGrant($actor, $target->roles()->get(), 'user');

            DB::table('school_user')->where('school_id', Tenant::id())->where('user_id', $target->id)
                ->update(['active' => true, 'deactivated_at' => null, 'deactivated_by' => null, 'updated_at' => now()]);

            Activities::log(Tenant::school(), 'staff', "Access for {$target->name} changed from inactive to active.");
        });
    }
}
