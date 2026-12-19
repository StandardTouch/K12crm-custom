<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class CorrectionRequest extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'fields' => 'array', 'documents' => 'array', 'previous_answers' => 'array',
        'new_answers' => 'array', 'resolved_at' => 'datetime',
    ];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
