<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Curriculum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A report card template: layout key (british, american, ib, cbse, early_years, moe) and its sections. */
class ReportTemplate extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_report_templates';

    protected $guarded = [];

    protected $casts = [
        'sections' => 'array',
        'is_default' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }
}
