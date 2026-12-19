<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ReferenceRequest extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'questions' => 'array', 'answers' => 'array', 'sent_at' => 'datetime', 'reminded_at' => 'datetime',
        'expires_at' => 'datetime', 'submitted_at' => 'datetime',
    ];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }
}
