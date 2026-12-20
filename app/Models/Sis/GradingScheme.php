<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Curriculum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A grading scheme. bands is a list of {min, max, label, label_ar, points}. locked_at set means it is in use. */
class GradingScheme extends Model
{
    use BelongsToSchool;

    public const TYPES = ['percent', 'letter', 'points', 'standards', 'rubric'];

    protected $table = 'sis_grading_schemes';

    protected $guarded = [];

    protected $casts = [
        'bands' => 'array',
        'rounding_decimals' => 'integer',
        'pass_mark' => 'float',
        'version' => 'integer',
        'locked_at' => 'datetime',
        'is_active' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}
