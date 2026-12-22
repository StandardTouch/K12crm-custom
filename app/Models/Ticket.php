<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'sla_due_at' => 'datetime', 'first_response_at' => 'datetime', 'resolved_at' => 'datetime',
        'survey_sent_at' => 'datetime', 'sla_breached' => 'boolean',
    ];

    public const PRIORITIES = ['urgent', 'normal', 'low'];
    public const CATEGORIES = ['general', 'documents', 'fees', 'admissions', 'transport', 'other'];

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function messages()
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    public function survey()
    {
        return $this->hasOne(TicketSurvey::class);
    }

    public function statusChanges()
    {
        return $this->morphMany(\App\Models\StatusChange::class, 'subject')->latest('id');
    }
}
