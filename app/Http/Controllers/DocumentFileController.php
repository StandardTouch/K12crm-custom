<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Document;
use App\Services\DocumentFiles;
use Illuminate\Http\Response;

class DocumentFileController extends Controller
{
    public function preview(Document $document)
    {
        $this->must('documents.view');
        abort_unless(DocumentFiles::visibleTo(auth('web')->user(), $document), 404);

        return DocumentFiles::preview($document);
    }

    public function zip(Application $application)
    {
        $this->must('documents.view');
        [$path, $name] = DocumentFiles::zip($application, auth('web')->user());

        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }
}
