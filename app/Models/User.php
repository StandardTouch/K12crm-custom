<?php

namespace App\Models;

use App\Notifications\StaffResetPasswordNotification;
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
        'two_factor_confirmed_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new StaffResetPasswordNotification($token));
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

    /** Campuses this staff user is bound to (SIS). Empty means all campuses. */
    public function campuses()
    {
        return $this->belongsToMany(Campus::class, 'campus_user')->withPivot('school_id')->withTimestamps();
    }
}
