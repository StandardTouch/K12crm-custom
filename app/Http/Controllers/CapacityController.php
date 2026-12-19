<?php

namespace App\Http\Controllers;

use App\Services\CapacityForecast;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Capacity forecast screen for the seats area. */
class CapacityController extends Controller
{
    public function index(Request $request)
    {
        $this->must('seats.view');
        $year = (int) ($request->query('year') ?: now()->addYear()->year);

        return Inertia::render('Seats/Forecast', [
            'year' => $year,
            'rows' => CapacityForecast::forYear($year),
            'retention' => round(CapacityForecast::RETENTION * 100),
        ]);
    }
}
