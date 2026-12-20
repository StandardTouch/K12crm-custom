<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A consent form for an audience. Each student in it gets one response. */
class ConsentForm extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_consent_forms';

    protected $guarded = [];

    protected $casts = [
        'audience_ids' => 'array',
        'due_on' => 'date',
        'is_demo' => 'boolean',
    ];

    public function responses(): HasMany
    {
        return $this->hasMany(ConsentResponse::class, 'form_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
