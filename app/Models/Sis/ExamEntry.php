<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A candidate sitting one paper, with accommodations and (once allocated) a room and seat. */
class ExamEntry extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_exam_entries';

    protected $guarded = [];

    protected $casts = ['accommodations' => 'array', 'seat_no' => 'integer'];

    public function paper(): BelongsTo
    {
        return $this->belongsTo(ExamPaper::class, 'paper_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }
}
