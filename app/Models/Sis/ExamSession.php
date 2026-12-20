<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An exam session: internal school exams or an external board's series (Cambridge, Pearson). */
class ExamSession extends Model
{
    use BelongsToSchool;

    public const KINDS = ['internal', 'external'];

    protected $table = 'sis_exam_sessions';

    protected $guarded = [];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_demo' => 'boolean',
    ];

    public function papers(): HasMany
    {
        return $this->hasMany(ExamPaper::class, 'session_id')->orderBy('paper_date')->orderBy('starts_at');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ExamEntry::class, 'session_id');
    }
}
