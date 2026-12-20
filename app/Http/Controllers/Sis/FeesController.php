<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Sis\Fees;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use Illuminate\Http\Request;

/** Manual reconciliation of fee payments by finance staff (SIS-17). */
class FeesController extends Controller
{
    public function verify(Request $request)
    {
        $this->must('sis_registrar.edit');
        $student = Student::findOrFail($request->route('student'));
        abort_unless(SisPolicy::canSeeStudent(auth('web')->user(), $student), 404);

        $data = $request->validate([
            'payment_id' => ['required', 'integer'],
            'reference' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            Fees::verify($student, Payment::findOrFail($data['payment_id']), $data['reference'], $data['note'] ?? null, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['fees' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_fees.flash_verified'));
    }
}
