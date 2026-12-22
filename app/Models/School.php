<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class School extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'settings' => 'array',
        'is_demo' => 'boolean',
        'sis_enabled' => 'boolean',
        'crm_enabled' => 'boolean',
        'sis_enabled_at' => 'datetime',
        'suspended_at' => 'datetime',
    ];

    /** A demo school (sample data, test sign-ins, dev panel). Real schools are never demo. */
    public function isDemo(): bool
    {
        return (bool) $this->is_demo;
    }

    public function educationGroup()
    {
        return $this->belongsTo(EducationGroup::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** The staff user who last switched SIS on (phase 5). */
    public function enabledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sis_enabled_by');
    }

    public function campuses(): HasMany
    {
        return $this->hasMany(Campus::class);
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class)->orderBy('sort_order');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'school_user')->wherePivot('active', true)->withTimestamps();
    }

    public function formatMoney(int $minor): string
    {
        return \App\Support\Money::format($minor, $this->currency);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }
}
