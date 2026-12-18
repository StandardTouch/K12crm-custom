<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ScoreRule extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = ['points' => 'integer', 'is_active' => 'boolean'];

    /** Conditions a school can use. Each one reads a single fact about the lead. */
    public const CONDITIONS = ['always', 'source', 'has_phone', 'has_email', 'has_grade'];

    /** The rules every school starts with. They match the scores the app gave before rules existed. */
    public const DEFAULTS = [
        ['label' => 'Base score', 'condition' => 'always', 'value' => null, 'points' => 20],
        ['label' => 'Referral or walk-in', 'condition' => 'source', 'value' => 'referral', 'points' => 25],
        ['label' => 'Walk-in', 'condition' => 'source', 'value' => 'walk-in', 'points' => 25],
        ['label' => 'Open day or tour', 'condition' => 'source', 'value' => 'open day', 'points' => 20],
        ['label' => 'Tour', 'condition' => 'source', 'value' => 'tour', 'points' => 20],
        ['label' => 'WhatsApp', 'condition' => 'source', 'value' => 'whatsapp', 'points' => 15],
        ['label' => 'Website', 'condition' => 'source', 'value' => 'website', 'points' => 10],
        ['label' => 'Phone number given', 'condition' => 'has_phone', 'value' => null, 'points' => 10],
        ['label' => 'Email given', 'condition' => 'has_email', 'value' => null, 'points' => 5],
        ['label' => 'Grade chosen', 'condition' => 'has_grade', 'value' => null, 'points' => 10],
    ];
}
