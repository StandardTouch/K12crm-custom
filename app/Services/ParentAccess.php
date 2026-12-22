<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Services\Sis\SisPolicy;

/** One rule for the parent portal: custody restrictions apply to admissions and money records too. */
class ParentAccess
{
    /** Invoices may have no application, so they are checked by family and child. */
    public static function canSeeInvoice(Guardian $g, ?Invoice $i): bool
    {
        return $i !== null && (int) $i->family_id === (int) $g->family_id
            && $i->student !== null && SisPolicy::canSeeStudent($g, $i->student);
    }

    /** A guardian may act on an application only if it is their family's and they may see the child. */
    public static function canSeeApplication(Guardian $g, ?Application $a): bool
    {
        return $a !== null && (int) $a->family_id === (int) $g->family_id
            && $a->student !== null && SisPolicy::canSeeStudent($g, $a->student);
    }
}
