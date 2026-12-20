<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A named set of filters on a list. Personal, or shared with the school's staff. */
class SavedView extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_saved_views';

    protected $guarded = [];

    protected $casts = ['filters' => 'array', 'shared' => 'boolean'];
}
