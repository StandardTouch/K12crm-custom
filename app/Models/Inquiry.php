<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Inquiry extends Model
{
    use BelongsToSchool;

    /**
     * Statuses staff can choose. 'Closed' is written only by DuplicateMerge for merged leads
     * and is not a status staff can choose.
     */
    public const STATUSES = ['New', 'Contacted', 'Follow-up', 'Tour Booked', 'Application Started', 'Waitlisted', 'Lost', 'Enrolled'];

    /** Inquiry status => pipeline stage (and board column). */
    public const STATUS_STAGE = [
        'New' => 'New Inquiry',
        'Contacted' => 'Contacted',
        'Follow-up' => 'Follow-up',
        'Tour Booked' => 'School Visit Booked',
        'Application Started' => 'Application Started',
        'Enrolled' => 'Enrolled',
        'Waitlisted' => 'Waitlisted',
        'Lost' => 'Rejected',
    ];

    public const UNKNOWN_CHILD = 'Not given yet';

    protected $guarded = [];

    protected $casts = [
        'child_dob' => 'date',
        'first_response_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    /** The school's own name for a status, when it renamed the matching stage. Null means use the normal label. */
    public static function statusLabels(): array
    {
        $stages = \App\Services\AdmissionStages::labels();
        $out = [];
        foreach (self::STATUSES as $status) {
            $key = self::STATUS_STAGE[$status];
            $label = $stages[$key] ?? null;
            $out[$status] = $status !== 'Lost' && $label && $label !== $key ? $label : null;
        }

        return $out;
    }

    public function campus()
    {
        return $this->belongsTo(Campus::class);
    }

    public function grade()
    {
        return $this->belongsTo(Grade::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')->latest();
    }

    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'subject');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(InquiryStatusHistory::class)->latest('id');
    }
}
