<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Room extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_rooms';

    protected $guarded = [];

    protected $casts = ['is_demo' => 'boolean'];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }
}
