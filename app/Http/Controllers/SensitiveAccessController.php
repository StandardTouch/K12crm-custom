<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\SensitiveAccessLog;
use App\Services\SensitiveAccess;
use Inertia\Inertia;

class SensitiveAccessController extends Controller
{
    /** Shows one sensitive answer, if the user may see it. Every call is logged. */
    public function reveal(Application $application, string $field)
    {
        $this->must(SensitiveAccess::PERMISSION);

        return response()->json(['value' => SensitiveAccess::reveal($application, $field, request()->ip())]);
    }

    /** Settings > Security > Access log: who opened sensitive fields, newest first. */
    public function index()
    {
        $this->must('security.audit');

        $logs = SensitiveAccessLog::where('subject_type', SensitiveAccessLog::SUBJECT_APPLICATION)
            ->with(['user:id,name', 'application:id,ref_no'])
            ->latest('id')->limit(300)->get()
            ->map(fn ($l) => [
                'id' => $l->id,
                'at' => $l->created_at->format('d M Y H:i'),
                'user' => $l->user?->name ?? 'Removed user',
                'application' => $l->application?->ref_no,
                'application_id' => $l->subject_id,
                'field' => $l->field,
                'ip' => $l->ip,
            ]);

        return Inertia::render('Security/AccessLog', ['logs' => $logs]);
    }
}
