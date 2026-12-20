<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** One item in the inspection evidence folders: a policy, evidence, a deadline or an acknowledgement. */
class EvidenceItem extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_evidence_items';

    protected $guarded = [];

    protected $casts = ['approved_on' => 'date', 'due_on' => 'date'];
}
