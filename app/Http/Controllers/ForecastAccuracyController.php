<?php

namespace App\Http\Controllers;

use App\Services\AiSales\ForecastAccuracy;
use Inertia\Inertia;

/** Read-only: how well the forecast tiers matched what happened. */
class ForecastAccuracyController extends Controller
{
    public function show()
    {
        $this->must('forecast.view');

        return Inertia::render('AiSales/Accuracy', ['report' => ForecastAccuracy::report()]);
    }
}
