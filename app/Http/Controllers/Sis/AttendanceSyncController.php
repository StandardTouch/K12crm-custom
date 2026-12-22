<?php

namespace App\Http\Controllers\Sis;

use App\Exceptions\NoAccess;
use App\Http\Controllers\Controller;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Services\Sis\Attendance;
use App\Services\Sis\SisRuleException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;

/**
 * Offline register sync (SIS-41). A phone queues changes while offline and posts them here when it is back.
 *  - client_id makes a resend a no-op (the same batch is never applied twice).
 *  - base_version is the register version the phone last saw. If the server moved on, each changed student
 *    whose code was changed by someone else (theirs) and is not the same as yours is a conflict: the server
 *    answers 409 with both codes and applies nothing until the phone sends a resolution per student
 *    (yours or theirs). Nothing is overwritten silently.
 */
class AttendanceSyncController extends Controller
{
    public function sync(Request $request)
    {
        $this->mustAny(['sis_attendance.take', 'sis_attendance.amend', 'sis_attendance.amend_own']);
        $user = auth('web')->user();
        $register = AttendanceRegister::with(['section', 'classGroup'])->findOrFail($request->route('register'));
        if (! Attendance::canChange($user, $register)) {
            throw new NoAccess($register->status === 'submitted' ? 'sis_attendance.amend' : 'sis_attendance.take');
        }

        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:80'],
            'base_version' => ['required', 'integer', 'min:0'],
            'loaded' => ['nullable', 'array', 'max:300'],
            'loaded.*' => ['nullable', 'string', 'max:5'],
            'changes' => ['present', 'array', 'max:200'],
            'changes.*.student_id' => ['required', 'integer'],
            'changes.*.code' => ['required', 'string', 'max:5'],
            'changes.*.minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'changes.*.reason' => ['nullable', 'string', 'max:255'],
            'resolve' => ['nullable', 'array', 'max:300'],
            'resolve.*' => ['in:yours,theirs'],
            'submit' => ['nullable', 'boolean'],
        ]);

        $key = 'sis-sync:'.$user->id.':'.$data['client_id'];
        if (! Cache::add($key, true, now()->addDays(2))) {
            return response()->json(['version' => (int) $register->fresh()->version, 'duplicate' => true]);
        }

        $loaded = $data['loaded'] ?? [];
        $resolve = $data['resolve'] ?? [];
        $conflicts = [];
        $theirs = $register->marks()->with('code:id,code')->get()->mapWithKeys(fn (AttendanceMark $m) => [$m->student_id => $m->code?->code]);

        if ((int) $register->version !== (int) $data['base_version']) {
            foreach ($data['changes'] as $change) {
                $sid = (int) $change['student_id'];
                $server = $theirs->get($sid);
                $seen = $loaded[$sid] ?? $loaded[(string) $sid] ?? null;
                if ($server !== null && $server !== $seen && $server !== $change['code']) {
                    $conflicts[] = ['studentId' => $sid, 'yours' => $change['code'], 'theirs' => $server];
                }
            }
            $unresolved = array_filter($conflicts, fn ($c) => ! isset($resolve[$c['studentId']]) && ! isset($resolve[(string) $c['studentId']]));
            if ($unresolved !== []) {
                Cache::forget($key);

                return response()->json(['version' => (int) $register->version, 'conflicts' => array_values($conflicts)], 409);
            }
        }

        $changes = array_values(array_filter($data['changes'], function ($change) use ($conflicts, $resolve) {
            foreach ($conflicts as $c) {
                if ($c['studentId'] === (int) $change['student_id']) {
                    return ($resolve[$c['studentId']] ?? $resolve[(string) $c['studentId']] ?? 'theirs') === 'yours';
                }
            }

            return true;
        }));

        try {
            Attendance::saveMarks($register, $changes, $user);
            if ($data['submit'] ?? false) {
                Attendance::submit($register->refresh(), $user, []);
            }
        } catch (SisRuleException $e) {
            Cache::forget($key);

            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'version' => (int) $register->refresh()->version,
            'applied' => count($changes),
            'resolvedConflicts' => count($conflicts),
            'submitted' => (bool) ($data['submit'] ?? false),
        ]);
    }
}
