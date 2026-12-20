<?php

namespace App\Models\Sis;

use App\Models\Campus;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The authority a campus reports to, with the format version it was checked against. */
class AuthorityProfile extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_authority_profiles';

    protected $guarded = [];

    protected $casts = [
        'effective_from' => 'date',
        'settings' => 'array',
        'is_active' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }
}
