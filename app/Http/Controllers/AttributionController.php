<?php

namespace App\Http\Controllers;

use App\Services\AttributionReport;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AttributionController extends Controller
{
    public function index(Request $request)
    {
        $this->must('reports.view');
        $this->must('reports.admissions.view');

        return Inertia::render('Reports/Attribution', AttributionReport::build((string) $request->query('model', 'linear')));
    }
}
