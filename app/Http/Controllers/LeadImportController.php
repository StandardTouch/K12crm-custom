<?php

namespace App\Http\Controllers;

use App\Services\LeadImport;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** CSV lead import screens: upload, preview, confirm. */
class LeadImportController extends Controller
{
    public function show(?string $import = null)
    {
        $this->must('inquiries.create');
        $preview = $import ? LeadImport::preview($import, Tenant::id()) : null;

        return Inertia::render('Inquiries/Import', [
            'importId' => $import,
            'preview' => $preview ? [
                'counts' => $preview['counts'],
                'rows' => collect($preview['rows'])->map(fn ($r) => ['line' => $r['line'], 'status' => $r['status'], 'reason' => $r['reason'],
                    'name' => $r['data']['child_name'] ?? null])->values(),
            ] : null,
        ]);
    }

    public function upload(Request $request)
    {
        $this->must('inquiries.create');
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:5120']);
        $id = LeadImport::store($request->file('file')->getRealPath(), Tenant::id());

        return redirect('/inquiries/import/'.$id);
    }

    public function confirm(string $import)
    {
        $this->must('inquiries.create');
        $result = LeadImport::confirm($import, Tenant::id());

        return redirect('/inquiries')->with('success', $result['created'].' leads imported. No messages were sent.');
    }
}
