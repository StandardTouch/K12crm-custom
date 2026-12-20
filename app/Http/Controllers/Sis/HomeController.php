<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Services\Sis\Sis;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** SIS home: a greeting, the active academic year, and tiles for the nav entries this user can open. */
class HomeController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis.access');
        $year = Sis::currentYear();

        return Inertia::render('Sis/Home', [
            'year' => $year ? ['id' => $year->id, 'name' => $year->name, 'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString()] : null,
            'userName' => $request->user('web')?->name,
        ]);
    }
}
