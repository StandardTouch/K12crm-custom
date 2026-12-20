<?php

namespace App\Models\Sis;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A decision in the shared-contact review: two guardians who share a phone or email are different people. */
class ContactReview extends Model
{
    use BelongsToSchool;

    protected $table = 'sis_contact_reviews';

    protected $guarded = [];
}
