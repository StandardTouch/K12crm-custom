<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class InquiryMerge extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['moved' => 'array', 'before' => 'array', 'undone_at' => 'datetime'];

    public function winner()
    {
        return $this->belongsTo(Inquiry::class, 'winner_id');
    }

    public function loser()
    {
        return $this->belongsTo(Inquiry::class, 'loser_id');
    }
}
