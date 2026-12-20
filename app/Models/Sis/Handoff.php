<?php

namespace App\Models\Sis;

use App\Models\Application;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One enrolled application waiting to become a student. One per application (idempotency key "app:{id}"). */
class Handoff extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['waiting', 'approved', 'done', 'review', 'failed'];

    protected $table = 'sis_handoffs';

    protected $guarded = [];

    protected $casts = [
        'approved_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReconciliationItem::class, 'handoff_id');
    }
}
