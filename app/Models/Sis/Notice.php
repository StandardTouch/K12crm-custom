<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A school notice to an audience. Each message or portal item it makes is a NoticeDelivery. */
class Notice extends Model
{
    use BelongsToSchool;

    public const AUDIENCES = ['school', 'campus', 'grade', 'section', 'class_group', 'students'];

    public const RECIPIENTS = ['guardians', 'students', 'staff'];

    public const CHANNELS = ['portal', 'email', 'sms', 'whatsapp'];

    public const STATUSES = ['draft', 'pending_approval', 'scheduled', 'sending', 'sent', 'rejected'];

    protected $table = 'sis_notices';

    protected $guarded = [];

    protected $casts = [
        'audience_ids' => 'array',
        'recipients' => 'array',
        'channels' => 'array',
        'scheduled_for' => 'datetime',
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NoticeDelivery::class, 'notice_id');
    }
}
