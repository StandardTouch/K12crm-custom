<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Credits a student needs in one area (linked to a subject), per curriculum. */
class GraduationRequirement extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_graduation_requirements';

    protected $guarded = [];

    protected $casts = ['credits_required' => 'float', 'is_demo' => 'boolean'];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }
}
