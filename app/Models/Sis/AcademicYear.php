<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An academic year. campus_id null means the year covers every campus. */
class AcademicYear extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['draft', 'active', 'closed'];

    protected $table = 'sis_academic_years';

    protected $guarded = [];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_demo' => 'boolean',
    ];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function terms(): HasMany
    {
        return $this->hasMany(Term::class, 'academic_year_id')->orderBy('sort')->orderBy('starts_on');
    }
}
