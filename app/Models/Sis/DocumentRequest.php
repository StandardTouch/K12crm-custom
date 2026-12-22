<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file the school asks a family to upload. */
class DocumentRequest extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_document_requests';

    protected $guarded = [];

    protected $casts = [
        'due_on' => 'date',
        'uploaded_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
