<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row of an import batch: its mapped data, outcome, the ids it created and the errors it had. */
class ImportRow extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_import_rows';

    protected $guarded = [];

    protected $casts = [
        'data' => 'array',
        'candidates' => 'array',
        'created_ids' => 'array',
        'errors' => 'array',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'batch_id');
    }
}
