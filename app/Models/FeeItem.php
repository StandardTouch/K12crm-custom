<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class FeeItem extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['taxable' => 'boolean', 'is_mandatory' => 'boolean', 'is_active' => 'boolean'];

    public const FREQUENCIES = ['one_time', 'annual', 'term', 'monthly'];

    public function grade()
    {
        return $this->belongsTo(Grade::class);
    }

    /** Active items for this grade and year, including those for every grade or every year. */
    public function scopeForGradeAndYear(Builder $q, ?int $gradeId, ?int $year): Builder
    {
        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('grade_id')->when($gradeId, fn ($x) => $x->orWhere('grade_id', $gradeId)))
            ->where(fn ($w) => $w->whereNull('academic_year')->when($year, fn ($x) => $x->orWhere('academic_year', $year)))
            ->orderBy('sort_order')->orderBy('id');
    }
}
