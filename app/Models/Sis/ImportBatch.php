<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One uploaded file for one import type (SIS-19). */
class ImportBatch extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_import_batches';

    protected $guarded = [];

    protected $casts = [
        'mapping' => 'array',
        'totals' => 'array',
        'finished_at' => 'datetime',
        'undone_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class, 'batch_id')->orderBy('row_number');
    }
}
