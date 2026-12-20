<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A candidate's result on one paper. Only approved rows are final; lane C reads them for the gradebook. */
class ExamResult extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['imported', 'approved'];

    protected $table = 'sis_exam_results';

    protected $guarded = [];

    protected $casts = [
        'mark' => 'decimal:2',
        'imported_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function paper(): BelongsTo
    {
        return $this->belongsTo(ExamPaper::class, 'paper_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
