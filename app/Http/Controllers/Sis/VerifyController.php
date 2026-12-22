<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Services\Sis\DigitalIds;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Public verification page for a digital ID. Shows valid or revoked, the name, school and version only. */
class VerifyController extends Controller
{
    public function show(Request $request, string $token)
    {
        // The school comes from the link. Old links without it show unknown.
        $school = School::where('slug', (string) $request->query('school'))->first();
        if (! $school) {
            return view('sis.verify', ['result' => DigitalIds::unknown()]);
        }

        $previous = Tenant::school();
        Tenant::set($school);
        try {
            $result = DigitalIds::verify($token, $request->query('s'));
        } finally {
            Tenant::set($previous);
        }

        return view('sis.verify', ['result' => $result]);
    }
}
