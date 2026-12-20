<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\Sis\IssuedDocument;
use App\Models\Sis\ReportCard;
use App\Services\Sis\IssuedDocuments;
use App\Services\Sis\SisPolicy;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Parent downloads of published report cards and school documents. The links are signed, and each download checks
 * again that the guardian may see this child and that the item is published (or not revoked).
 */
class ParentReportsController extends Controller
{
    public function card(\Illuminate\Http\Request $request)
    {
        $guardian = $this->guardian();
        $card = ReportCard::with('student')->findOrFail($request->route('card'));
        if (! $card->student || ! SisPolicy::canSeeStudent($guardian, $card->student) || $card->status !== 'published') {
            throw new NotFoundHttpException;
        }
        if (! $card->pdf_path || ! Storage::disk('local')->exists($card->pdf_path)) {
            throw new NotFoundHttpException;
        }

        return response(Storage::disk('local')->get($card->pdf_path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="report-card-'.$card->id.'.pdf"',
        ]);
    }

    public function document(\Illuminate\Http\Request $request)
    {
        $guardian = $this->guardian();
        $document = IssuedDocument::with('student')->findOrFail($request->route('document'));
        if (! $document->student || ! SisPolicy::canSeeStudent($guardian, $document->student) || $document->isRevoked()) {
            throw new NotFoundHttpException;
        }
        $path = IssuedDocuments::pdfPath($document);
        if (! $path) {
            throw new NotFoundHttpException;
        }

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$document->number.'.pdf"',
        ]);
    }

    private function guardian(): Guardian
    {
        $guardian = auth('parent')->user();
        if (! $guardian instanceof Guardian) {
            throw new NotFoundHttpException;
        }

        return $guardian;
    }
}
