<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\ConferenceSlot;
use App\Models\Sis\ConsentResponse;
use App\Models\Sis\DocumentRequest;
use App\Models\Sis\SchoolLetter;
use App\Models\Student;
use App\Services\Sis\FamilyWorkflows;
use App\Services\Sis\SisRuleException;
use Illuminate\Http\Request;

/** Parent side of family workflows: book a conference, sign a consent, upload a document, open a letter. */
class FamilyParentController extends Controller
{
    public function book(Request $request)
    {
        $guardian = $request->user('parent');
        $student = Student::findOrFail($request->route('student'));
        $slot = ConferenceSlot::findOrFail($request->route('slot'));

        try {
            FamilyWorkflows::book($slot, $student, $guardian);
        } catch (SisRuleException $e) {
            return back()->withErrors(['slot' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.parent_booked'));
    }

    public function cancel(Request $request)
    {
        $guardian = $request->user('parent');
        $student = Student::findOrFail($request->route('student'));
        $slot = ConferenceSlot::findOrFail($request->route('slot'));

        try {
            FamilyWorkflows::cancelBooking($slot, $student, $guardian);
        } catch (SisRuleException $e) {
            return back()->withErrors(['slot' => $e->getMessage()]);
        } catch (\App\Exceptions\NoAccess) {
            abort(404);
        }

        return back()->with('success', __('sis_families.flash_booking_cancelled'));
    }

    public function answer(Request $request)
    {
        $guardian = $request->user('parent');
        $response = ConsentResponse::findOrFail($request->route('response'));
        $data = $request->validate([
            'decision' => ['required', 'in:signed,declined'],
            'typed_name' => ['required_if:decision,signed', 'nullable', 'string', 'max:120'],
            'accept' => ['accepted_if:decision,signed'],
        ]);

        try {
            FamilyWorkflows::answer($response, $guardian, $data['decision'], $data['typed_name'] ?? null, $request->ip());
        } catch (SisRuleException $e) {
            return back()->withErrors(['typed_name' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.parent_answered'));
    }

    public function upload(Request $request)
    {
        $guardian = $request->user('parent');
        $document = DocumentRequest::findOrFail($request->route('document'));
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']]);

        try {
            FamilyWorkflows::upload($document, $guardian, $request->file('file'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.parent_uploaded'));
    }

    public function letter(Request $request)
    {
        $guardian = $request->user('parent');
        $letter = SchoolLetter::with('student')->findOrFail($request->route('letter'));
        abort_unless(\App\Services\Sis\SisPolicy::canSeeStudent($guardian, $letter->student), 404);

        return response(FamilyWorkflows::letterPdf($letter), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="letter-'.$letter->id.'.pdf"',
        ]);
    }
}
