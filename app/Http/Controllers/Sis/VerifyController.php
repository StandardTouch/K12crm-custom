<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Services\Sis\DigitalIds;
use Illuminate\Http\Request;

/** Public verification page for a digital ID. Shows valid or revoked, the name, school and version only. */
class VerifyController extends Controller
{
    public function show(Request $request, string $token)
    {
        return view('sis.verify', [
            'result' => DigitalIds::verify($token, $request->query('s')),
        ]);
    }
}
