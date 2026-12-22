<?php

namespace App\Models;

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
    ];

    public function schools()
    {
        return $this->belongsToMany(School::class, 'school_user')->withTimestamps();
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
