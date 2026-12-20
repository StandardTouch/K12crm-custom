<?php

namespace App\Http\Controllers\Sis\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Sis\Enrollment;
use App\Models\Sis\Handoff;
use App\Models\Student;
use App\Services\Sis\Handoffs;
use App\Services\Sis\SisAudit;
use App\Services\Sis\SyncEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The CRM-to-SIS API. Every call runs as the key's school (SisApiAuth). A handoff with an Idempotency-Key header
 * is recorded once: a replay returns the first answer with the same key. Reads are audited with source api.
 */
class V1Controller extends Controller
{
    public function handoff(Request $request): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key', '');
        $data = $request->validate(['application_id' => ['required', 'integer']]);
        if ($key === '' || strlen($key) > 100) {
            return response()->json(['error' => 'idempotency_key_required'], 422);
        }

        $scope = 'api:handoff:'.$key;
        $existing = SyncEvents::record('in', 'api', 'handoff', ['application_id' => $data['application_id']], $scope, null, 'pending');
        if ($existing->status === 'done') {
            if (($existing->payload['application_id'] ?? null) !== $data['application_id']) {
                return response()->json(['error' => 'idempotency_key_reused'], 422);
            }

            return response()->json(['replayed' => true] + ($existing->payload['response'] ?? []), 200);
        }

        $app = Application::find($data['application_id']);
        if (! $app) {
            return response()->json(['error' => 'not_found'], 404);
        }
        if ($app->stage !== 'Enrolled') {
            return response()->json(['error' => 'application_not_enrolled'], 422);
        }

        $handoff = Handoffs::queue($app);
        $response = ['handoff_id' => $handoff->id, 'status' => $handoff->status];
        $existing->forceFill(['status' => 'done', 'attempts' => 1, 'payload' => ['application_id' => $data['application_id'], 'response' => $response]])->save();

        return response()->json($response, 202);
    }

    public function student(Request $request, string $studentNo): JsonResponse
    {
        $student = Student::where('student_no', $studentNo)->first();
        if (! $student) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $active = $student->enrollments()->where('status', 'active')->with(['grade:id,name', 'campus:id,name'])->first();
        SisAudit::record('api.student.read', $student, null, null, 'api', null);

        return response()->json([
            'student_no' => $student->student_no,
            'first_name' => $student->first_name,
            'last_name' => $student->last_name,
            'first_name_ar' => $student->first_name_ar,
            'last_name_ar' => $student->last_name_ar,
            'date_of_birth' => $student->date_of_birth?->toDateString(),
            'sis_status' => $student->sis_status,
            'grade' => $active?->grade?->name,
            'campus' => $active?->campus?->name,
        ]);
    }

    public function enrollments(Request $request): JsonResponse
    {
        $data = $request->validate(['since' => ['required', 'date']]);
        $rows = Enrollment::with(['student:id,student_no', 'grade:id,name', 'campus:id,name'])
            ->where('updated_at', '>=', $data['since'])
            ->orderBy('id')->limit(200)->get();

        SisAudit::record('api.enrollments.read', null, null, ['since' => $data['since'], 'rows' => $rows->count()], 'api', null);

        return response()->json([
            'data' => $rows->map(fn (Enrollment $e) => [
                'id' => $e->id,
                'student_no' => $e->student?->student_no,
                'status' => $e->status,
                'campus' => $e->campus?->name,
                'grade' => $e->grade?->name,
                'starts_on' => $e->starts_on?->toDateString(),
                'ends_on' => $e->ends_on?->toDateString(),
                'authority_status' => $e->authority_status,
                'updated_at' => $e->updated_at?->toDateTimeString(),
            ])->values(),
        ]);
    }
}
