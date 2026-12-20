<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Grade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A period in which students or parents choose subjects (electives), with options and capacities. */
class SubjectWindow extends Model
{
    use BelongsToSchool;

    public const AUDIENCES = ['students', 'parents', 'both'];

    protected $table = 'sis_subject_windows';

    protected $guarded = [];

    protected $casts = ['opens_on' => 'date', 'closes_on' => 'date', 'is_demo' => 'boolean'];

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(SubjectWindowOption::class, 'window_id');
    }

    public function choices(): HasMany
    {
        return $this->hasMany(SubjectChoice::class, 'window_id');
    }

    /** Scope: windows open on a date. */
    public function scopeOpenOn($query, $date)
    {
        return $query->where('opens_on', '<=', $date)->where('closes_on', '>=', $date);
    }
}
