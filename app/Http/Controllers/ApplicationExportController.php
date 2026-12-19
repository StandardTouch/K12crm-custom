<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\ApplicationExport;
use App\Services\ApplicationPdfMerger;
use App\Services\Pdf;

class ApplicationExportController extends Controller
{
    public function pdf(\Illuminate\Http\Request $request, Application $application)
    {
        $this->must('applications.view');
        $data = ApplicationExport::data($application, auth('web')->user(), $request->ip());

        $cover = Pdf::bytes('pdf.application', $data);
        [$bytes] = ApplicationPdfMerger::merge($cover, $data['pdfs'] ?? []);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="application-'.$application->ref_no.'.pdf"',
        ]);
    }
}
