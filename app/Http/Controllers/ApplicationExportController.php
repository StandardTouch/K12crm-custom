<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\ApplicationExport;
use App\Services\Pdf;

class ApplicationExportController extends Controller
{
    public function pdf(\Illuminate\Http\Request $request, Application $application)
    {
        $this->must('applications.view');
        $data = ApplicationExport::data($application, auth('web')->user(), $request->ip());

        return Pdf::render('pdf.application', $data, 'application-'.$application->ref_no.'.pdf');
    }
}
