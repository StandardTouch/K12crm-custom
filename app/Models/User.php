<?php

namespace App\Models;

use App\Notifications\StaffResetPasswordNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $casts = [
        'password' => 'hashed',
        'is_demo' => 'boolean',
        'is_super_admin' => 'boolean',
        'email_unproven' => 'boolean',
        'two_factor_confirmed_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new StaffResetPasswordNotification($token));
    }

    /**
     * For an account whose email was never proven (made from a link shown on a demo school's screen): whoever made
     * it may know the password, so every way in is replaced before a live school trusts the account.
     */
    public function replaceCredentials(string $password): void
    {
        $this->forceFill([
            'password' => $password, 'remember_token' => null, 'email_unproven' => false,
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
        ])->save();
        \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $this->id)->delete();
    }

    /** Active memberships only. Use allSchools() for writes and for checks that must see inactive rows. */
    public function schools()
    {
        return $this->belongsToMany(School::class, 'school_user')
            ->withPivot(['active', 'away_from_assignment'])
            ->wherePivot('active', true)
            ->withTimestamps();
    }

    /** Every membership, including deactivated ones. */
    public function allSchools()
    {
        return $this->belongsToMany(School::class, 'school_user')->withTimestamps();
    }

    /** Staff of one school: members with at least one role there that is not Student or Parent. Never the super admin. */
    public function scopeStaffOf(Builder $q, ?int $schoolId): Builder
    {
        if ($schoolId === null) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where('users.is_super_admin', false)
            ->whereHas('schools', fn ($s) => $s->where('schools.id', $schoolId))
            ->whereExists(fn ($e) => $e->selectRaw('1')->from('model_has_roles as mhr')
                ->join('roles', 'roles.id', '=', 'mhr.role_id')
                ->whereColumn('mhr.model_id', 'users.id')
                ->where('mhr.model_type', (new self)->getMorphClass())
                ->where('mhr.school_id', $schoolId)
                ->whereNotIn('roles.name', ['Student', 'Parent']));
    }

    /** Bell notifications for the school in use. Platform system alerts always show. */
    public function schoolNotifications()
    {
        $query = $this->notifications();
        $id = \App\Support\Tenant::id();
        if ($id === null) {
            return $query;
        }

        return $query->where(fn ($w) => $w->whereNull('data->school_id')->orWhere('data->school_id', $id)->orWhere('data->kind', 'system.alert'));
    }

    /** Campuses this staff user is bound to (SIS). Empty means all campuses. */
    public function campuses()
    {
        return $this->belongsToMany(Campus::class, 'campus_user')->withPivot('school_id')->withTimestamps();
    }
}
