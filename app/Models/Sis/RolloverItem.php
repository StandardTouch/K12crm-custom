<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One student in a rollover run. Applied once; a rerun skips applied items. */
class RolloverItem extends Model
{
    use BelongsToSchool;

    public const ACTIONS = ['promote', 'retain', 'graduate', 'withdraw', 'decision', 'leave'];

    protected $table = 'sis_rollover_items';

    protected $guarded = [];

    protected $casts = [
        'applied_at' => 'datetime',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(RolloverRun::class, 'run_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function nextGrade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'next_grade_id');
    }

    public function nextSection(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'next_section_id');
    }
}
