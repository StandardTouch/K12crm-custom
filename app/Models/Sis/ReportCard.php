<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One student's report for one grading period. data is the snapshot the PDF is drawn from.
 * Statuses: draft, review, approved, published. Approved and published cards are read-only.
 */
class ReportCard extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['draft', 'review', 'approved', 'published'];

    protected $table = 'sis_report_cards';

    protected $guarded = [];

    protected $casts = [
        'data' => 'array',
        'revision' => 'integer',
        'approved_at' => 'datetime',
        'published_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(GradingPeriod::class, 'grading_period_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ReportTemplate::class, 'template_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ReportComment::class, 'report_card_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ReportCardRevision::class, 'report_card_id')->orderBy('revision');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function isLocked(): bool
    {
        return in_array($this->status, ['approved', 'published'], true);
    }
}
