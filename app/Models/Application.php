<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Services\AdmissionStages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Application extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'answers' => 'array',
        'checklist' => 'array',
        'submitted_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public const STAGES = [
        'New Inquiry', 'Contacted', 'Follow-up', 'School Visit Booked', 'Application Started',
        'Application Submitted', 'Documents Pending', 'Assessment Scheduled', 'Under Review',
        'Admission Approved', 'Offer Sent', 'Offer Accepted', 'Payment Pending',
        'Registration Pending', 'Enrolled',
    ];

    public const END_STATUSES = ['Waitlisted', 'Rejected', 'Withdrawn', 'Closed'];

    /** Allowed stage moves. Anything else is blocked. */
    public const TRANSITIONS = [
        'Application Started' => ['Application Submitted', 'Withdrawn'],
        'Application Submitted' => ['Documents Pending', 'Assessment Scheduled', 'Under Review', 'Withdrawn'],
        'Documents Pending' => ['Application Submitted', 'Assessment Scheduled', 'Under Review', 'Withdrawn'],
        'Assessment Scheduled' => ['Under Review', 'Documents Pending', 'Withdrawn'],
        'Under Review' => ['Admission Approved', 'Waitlisted', 'Rejected', 'Documents Pending', 'Withdrawn'],
        'Admission Approved' => ['Offer Sent', 'Withdrawn'],
        'Offer Sent' => ['Offer Accepted', 'Withdrawn', 'Closed'],
        'Offer Accepted' => ['Payment Pending', 'Withdrawn'],
        'Payment Pending' => ['Registration Pending', 'Withdrawn'],
        'Registration Pending' => ['Enrolled', 'Withdrawn'],
        // Withdrawing after enrolment needs the approve permission and a reason (see Pipeline).
        'Enrolled' => ['Withdrawn'],
        'Waitlisted' => ['Under Review', 'Rejected', 'Withdrawn'],
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function inquiry()
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function campus()
    {
        return $this->belongsTo(Campus::class);
    }

    public function grade()
    {
        return $this->belongsTo(Grade::class);
    }

    public function form()
    {
        return $this->belongsTo(ApplicationForm::class, 'form_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class)->latest();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->with('documentType');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->with('reviewer');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class)->latest();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->latest();
    }

    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')->latest();
    }

    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'subject');
    }

    public function canMoveTo(string $stage): bool
    {
        return AdmissionStages::allowed($this->stage, $stage);
    }
}
