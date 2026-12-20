<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Phase 5 (SIS) engagement record. Table: sis_portfolio_items. Access is decided in the matching service under App\Services\Sis. */
class PortfolioItem extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_portfolio_items';

    protected $guarded = [];

    protected $casts = ['approved_at' => 'datetime'];

    public function student()
    {
        return $this->belongsTo(\App\Models\Student::class);
    }
}
