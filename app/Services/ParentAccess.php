<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Guardian;
use App\Services\Sis\SisPolicy;

/** One rule for the parent portal: custody restrictions apply to admissions and money records too. */
class ParentAccess
{
    /** A guardian may act on an application only if it is their family's and they may see the child. */
    public static function canSeeApplication(Guardian $g, ?Application $a): bool
    {
        return $a !== null && (int) $a->family_id === (int) $g->family_id
            && $a->student !== null && SisPolicy::canSeeStudent($g, $a->student);
    }
}
