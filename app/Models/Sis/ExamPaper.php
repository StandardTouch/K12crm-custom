<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Sis\Subject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One paper in a session: subject, date, start time, length, and the rooms it runs in. */
class ExamPaper extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_exam_papers';

    protected $guarded = [];

    protected $casts = [
        'paper_date' => 'date',
        'room_ids' => 'array',
        'duration_minutes' => 'integer',
        'is_demo' => 'boolean',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class, 'session_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ExamEntry::class, 'paper_id');
    }

    public function invigilators(): HasMany
    {
        return $this->hasMany(ExamInvigilator::class, 'paper_id');
    }
}
