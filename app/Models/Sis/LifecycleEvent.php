<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student lifecycle step (promote, withdraw, graduate...). Kept forever; history is never edited. */
class LifecycleEvent extends Model
{
    use BelongsToSchool;

    public const TYPES = ['promote', 'retain', 'transfer', 'withdraw', 'graduate', 'archive', 'reactivate'];

    protected $table = 'sis_lifecycle_events';

    protected $guarded = [];

    protected $casts = [
        'effective_on' => 'date',
        'leaving_letter' => 'boolean',
        'data' => 'array',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
