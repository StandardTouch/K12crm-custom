<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A transcript or school letter. Authority-issued documents are recorded only (no PDF generated here). */
class IssuedDocument extends Model
{
    use BelongsToSchool;

    public const TYPES = ['transcript', 'enrollment_certificate', 'good_conduct', 'leaving_letter'];

    protected $table = 'sis_issued_documents';

    protected $guarded = [];

    protected $casts = [
        'issued_at' => 'datetime',
        'revoked_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
