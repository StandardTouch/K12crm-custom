<?php

namespace App\Models\Concerns;

use App\Models\School;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every school-owned model uses this. A global scope filters all queries to the
 * current school, and new rows get school_id automatically.
 * Only the demo group admin area may call withoutGlobalScope(SchoolScope::class).
 */
trait BelongsToSchool
{
    public static function bootBelongsToSchool(): void
    {
        static::addGlobalScope('school', function (Builder $builder) {
            $id = Tenant::id();
            if ($id !== null) {
                $builder->where($builder->getModel()->getTable().'.school_id', $id);
            }
        });

        static::creating(function ($model) {
            if (empty($model->school_id) && Tenant::id() !== null) {
                $model->school_id = Tenant::id();
            }
        });
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
