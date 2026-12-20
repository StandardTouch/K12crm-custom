<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) engagement record. Table: sis_journal_entries. Access is decided in the matching service under App\Services\Sis. */
class JournalEntry extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_journal_entries';

    protected $guarded = [];

    protected $casts = ['observed_on' => 'date', 'approved_at' => 'datetime'];

    public function student()
    {
        return $this->belongsTo(\App\Models\Student::class);
    }

    public function author()
    {
        return $this->belongsTo(\App\Models\User::class, 'author_id');
    }
}
