<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\ApplicationForm;
use App\Models\Appointment;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Student;
use App\Models\Application as ApplicationModel;
use App\Services\Activities;
use App\Services\ApplicationForms;
use App\Services\AppointmentConfirmations;
use App\Services\Alerts\FailureLog;
use App\Services\Automation;
use App\Services\CreditNotes;
use App\Services\Deposits;
use App\Services\Finance;
use App\Services\Messaging;
use App\Services\PaymentReceipts;
use App\Services\Payments\PaymentGateway;
use App\Services\Offers;
use App\Services\Pipeline;
use App\Services\Sequences;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Parent portal. Every action goes through the parent guard and checks that the
 * record belongs to this guardian's family. Changing an ID in the URL returns 404.
 */
class ParentController extends Controller
{
    public function dashboard(Request $request)
    {
        $guardian = $request->user('parent');
        $family = $guardian->family;
        $online = PaymentGateway::driver() !== 'null';

        $visibleIds = $guardian->visibleStudentIds();
        $apps = $family->applications()->whereIn('student_id', $visibleIds)->get(['id', 'ref_no', 'stage']);
        // Only what the family sent or received: application messages also go to referees.
        $familyAddresses = $family->guardians()->get()->flatMap(fn ($g) => [$g->email, $g->phone])
            ->push($family->primary_email, $family->primary_phone)->filter()->unique()->values();

        return Inertia::render('Parent/Dashboard', [
            'applicationsForBooking' => $apps->map(fn ($a) => ['id' => $a->id, 'label' => $a->ref_no.' · '.(\App\Services\AdmissionStages::labels()[$a->stage] ?? $a->stage)])->values(),
            'thread' => Message::where('subject_type', (new Application)->getMorphClass())->whereIn('subject_id', $apps->pluck('id'))
                ->whereIn('channel', ['email', 'whatsapp', 'sms'])
                ->where(fn ($q) => $q->where('direction', 'in')->orWhereIn('to_address', $familyAddresses))
                ->latest('id')->limit(50)->get()->reverse()->values()->map(fn ($m) => [
                    'id' => $m->id, 'application_id' => $m->subject_id, 'mine' => $m->direction === 'in', 'body' => $m->body,
                    'at' => $m->created_at->format('d M Y H:i'),
                ]),
            'guardian' => $guardian->name,
            'schoolName' => Tenant::school()->name,
            'children' => Student::whereIn('id', $visibleIds)->with(['applications' => fn ($q) => $q->with(['grade', 'campus', 'offers', 'invoices', 'documents.documentType'])])->get()->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->fullName(),
                'dob' => $s->date_of_birth?->format('d M Y'),
                'sisUrl' => \App\Services\Sis\Sis::enabled() && filled($s->student_no) ? '/parent/sis/children/'.$s->id : null,
                'canApply' => $s->applications->isEmpty(),
                'applications' => $s->applications->map(fn ($a) => [
                    'id' => $a->id, 'ref' => $a->ref_no, 'stage' => $a->stage, 'stageLabel' => \App\Services\AdmissionStages::labels()[$a->stage] ?? $a->stage, 'grade' => $a->grade->name, 'campus' => $a->campus->name,
                    'checklist' => $this->checklist($a),
                    'documents' => $a->documents->reject(fn ($d) => $d->documentType?->is_confidential)->map(fn ($d) => ['id' => $d->id, 'type' => $d->documentType->name, 'status' => $d->status, 'reason' => $d->reason, 'requires_expiry' => (bool) $d->documentType->requires_expiry, 'expires_at' => $d->expires_at?->toDateString()]),
                    'offers' => $a->offers->map(fn ($o) => ['id' => $o->id, 'status' => $o->status, 'expires_label' => $o->expires_on?->format('d M Y'), 'days_left' => $o->expires_on ? (int) today()->diffInDays($o->expires_on, false) : null, 'body' => app()->getLocale() === 'ar' && filled($o->body_ar) ? $o->body_ar : $o->body_en, 'conditions' => $o->conditions->map(fn ($c) => $this->conditionText($c))->values()]),
                    'invoices' => $a->invoices->map(fn ($i) => ['id' => $i->id, 'number' => $i->number, 'total' => Tenant::school()->formatMoney($i->total_minor), 'status' => $i->status, 'dueNow' => Money::format(Finance::balanceDue($i), $i->currency), 'payable' => $online && $i->isOpen() && Finance::balanceDue($i) > 0, 'receipts' => $i->payments()->whereIn('status', Payment::REFUNDABLE)->get()->map(fn ($p) => ['id' => $p->id, 'amount' => Tenant::school()->formatMoney($p->amount_minor), 'paid_at' => $p->paid_at?->format('d M Y')])->values()]),
                    'nextStep' => $this->nextStep($a),
                    'correction' => $this->correction($a),
                ]),
            ]),
            // Only open slots, and never a title: a booked slot's title carries another family's child name.
            'slots' => Appointment::openSlots()->with('campus:id,name')->orderBy('starts_at')->limit(8)->get()->map(fn ($a) => [
                'id' => $a->id, 'type' => $a->type, 'campus' => $a->campus?->name,
                'when' => $a->starts_at->format('D d M, H:i'), 'capacity' => $a->capacity,
            ]),
            'paymentsPending' => ! $online,
        ]);
    }

    public function newApplication(Request $request, Student $student)
    {
        $this->ensureOwnsStudent($student);
        $latest = $this->latestApplication($student);
        if ($this->blocked($latest)) {
            return $this->alreadyApplied();
        }
        $form = ApplicationForm::where('audience', 'parent')->where('status', 'published')->latest('version')->first();

        return Inertia::render('Parent/ApplicationWizard', [
            'student' => ['id' => $student->id, 'name' => $student->fullName()],
            'form' => $form ? ['name' => $form->name, 'version' => $form->version, 'steps' => $form->schema['steps'] ?? []] : null,
            'suggestedGrade' => $this->suggestGrade($student),
            'grades' => \App\Models\Grade::orderBy('sort_order')->get(['id', 'name']),
            'campuses' => \App\Models\Campus::orderBy('name')->get(['id', 'name']),
            'current' => $latest ? ['grade_id' => $latest->grade_id, 'campus_id' => $latest->campus_id, 'answers' => $latest->answers ?? []] : null,
        ]);
    }

    /** A parent adds a sibling to their own family. */
    public function addChild(Request $request)
    {
        $guardian = $request->user('parent');
        $data = $request->validate([
            'first_name' => 'required|string|max:80', 'last_name' => 'required|string|max:80',
            'date_of_birth' => 'required|date|before:today', 'gender' => 'nullable|in:male,female',
        ]);
        $student = Student::create($data + ['family_id' => $guardian->family_id, 'is_demo' => (bool) $guardian->is_demo]);

        return redirect('/parent/children/'.$student->id.'/apply')->with('success', __('parent_portal.child_added'));
    }

    /** Save as draft: creates or updates the application. Multiple sessions allowed. */
    public function saveDraft(Request $request, Student $student)
    {
        $this->ensureOwnsStudent($student);
        $data = $this->draftData($request);
        $latest = $this->latestApplication($student);
        if ($this->blocked($latest)) {
            return $this->alreadyApplied();
        }
        $this->upsertDraft($student, $latest, $data);

        return back()->with('success', __('parent_portal.draft_saved'));
    }

    /** Submit: saves what was posted, checks required fields, then moves to Application Submitted. */
    public function submit(Request $request, Student $student)
    {
        $this->ensureOwnsStudent($student);
        $data = $this->draftData($request);
        $latest = $this->latestApplication($student);
        if ($this->blocked($latest)) {
            return $this->alreadyApplied();
        }
        $app = $this->upsertDraft($student, $latest, $data);
        $missing = ApplicationForms::missingRequired($app);
        if ($missing) {
            return back()->withErrors(['submit' => __('parent_portal.fill_in', ['fields' => implode(', ', $missing)])]);
        }

        $app->update(['submitted_at' => now()]);
        Pipeline::move($app, 'Application Submitted', null, 'Parent submitted the application');
        $this->ensureDocumentChecklist($app);

        return redirect('/parent')->with('success', __('parent_portal.submitted', ['ref' => $app->ref_no]));
    }

    private function draftData(Request $request): array
    {
        $data = $request->validate(['grade_id' => 'required|integer', 'campus_id' => 'required|integer', 'answers' => 'nullable|array']);
        // Scoped lookups: another school's id is a 404.
        \App\Models\Grade::findOrFail($data['grade_id']);
        \App\Models\Campus::findOrFail($data['campus_id']);

        return $data;
    }

    private function latestApplication(Student $student): ?Application
    {
        return Application::where('student_id', $student->id)->latest('id')->first();
    }

    /** One application per child from the portal. Staff handle re-applications. */
    private function blocked(?Application $app): bool
    {
        return $app !== null && $app->stage !== 'Application Started';
    }

    private function alreadyApplied()
    {
        return redirect('/parent')->withErrors(['application' => __('parent_portal.open_application')]);
    }

    private function upsertDraft(Student $student, ?Application $app, array $data): Application
    {
        $app ??= Application::create([
            'ref_no' => Sequences::next('APP'),
            'student_id' => $student->id,
            'family_id' => $student->family_id,
            'campus_id' => $data['campus_id'],
            'grade_id' => $data['grade_id'],
            'form_id' => ApplicationForm::where('audience', 'parent')->where('status', 'published')->value('id'),
            'academic_year' => (int) now()->format('Y') + 1,
            'stage' => 'Application Started',
        ]);
        $app->update([
            'answers' => array_merge($app->answers ?? [], $data['answers'] ?? []),
            'grade_id' => $data['grade_id'], 'campus_id' => $data['campus_id'],
        ]);

        return $app->fresh();
    }

    public function upload(Request $request, Document $document)
    {
        abort_unless(\App\Services\ParentAccess::canSeeApplication($request->user('parent'), $document->application), 404);
        $data = $request->validate(['file' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png', 'expires_at' => 'nullable|date|after:today']);
        if ($document->documentType?->requires_expiry && empty($data['expires_at'])) {
            return back()->withErrors(['expires_at' => __('parent_portal.expiry_required')]);
        }
        $file = $request->file('file');
        $path = $file->store('documents/'.Tenant::id(), 'local');

        $document->update([
            'file_name' => $file->getClientOriginalName(),
            'storage_path' => $path,
            'version' => $document->version + 1,
            'status' => 'Pending',
            'reason' => null,
            'expires_at' => $data['expires_at'] ?? null,
        ]);
        Activities::log($document->application, 'system', 'Parent uploaded '.$document->documentType->name.' (v'.$document->version.')', null);

        return redirect('/parent')->with('success', __('parent_portal.uploaded'));
    }

    public function book(Request $request, Application $application)
    {
        abort_unless(\App\Services\ParentAccess::canSeeApplication($request->user('parent'), $application), 404);
        $data = $request->validate(['appointment_id' => ['required', 'integer']]);
        $taken = Appointment::where('subject_type', $application->getMorphClass())->where('subject_id', $application->id)->where('status', 'Booked')->exists();
        if ($taken) {
            return back()->withErrors(['appointment' => __('parent_portal.already_booked')]);
        }
        // The lock makes two parents wait for each other, so only one gets the slot. Booking does not move the stage.
        $appt = DB::transaction(function () use ($data, $application) {
            $slot = Appointment::openSlots()->whereKey($data['appointment_id'])->lockForUpdate()->first();
            if (! $slot) {
                return null;
            }
            $slot->update([
                'subject_type' => $application->getMorphClass(), 'subject_id' => $application->id,
                'title' => ucfirst(str_replace('_', ' ', $slot->type)).' · '.$application->student->fullName(),
            ]);
            Activities::log($application, 'system', 'Parent booked '.$slot->title.' for '.$slot->starts_at->format('d M H:i'), null);

            return $slot;
        });
        if (! $appt) {
            return back()->withErrors(['appointment' => __('admissions_flow.slot_taken')]);
        }
        AppointmentConfirmations::send($appt);

        return redirect('/parent')->with('success', __('admissions_flow.visit_booked'));
    }

    public function acceptOffer(Request $request, Offer $offer)
    {
        $this->ensureOwnsOffer($offer);
        $data = $request->validate(['decision' => 'required|in:accept,decline']);
        if ($offer->status === 'Sent' && $offer->expires_on && $offer->expires_on->lt(today())) {
            Offers::expireOne($offer);

            return back()->withErrors(['offer' => __('admissions.offers.expired', ['date' => $offer->expires_on->format('d M Y')])]);
        }
        if ($offer->status !== 'Sent' || $offer->application->stage !== 'Offer Sent') {
            return back()->withErrors(['offer' => __('admissions.offers.not_open')]);
        }
        DB::transaction(function () use ($offer, $data) {
            if ($data['decision'] === 'accept') {
                Offers::transition($offer, 'Accepted', null, 'Parent response', ['responded_at' => now()]);
                Pipeline::move($offer->application, 'Offer Accepted', null, 'Parent accepted the offer');
                Pipeline::move($offer->application, 'Payment Pending', null, 'Waiting for registration fee');
                // Deposit first, so the fee invoice comes after it and can be credited once it is paid.
                Deposits::invoiceOnAcceptance($offer->application);
                Finance::invoiceFor($offer->application);
            } else {
                Offers::transition($offer, 'Declined', null, 'Parent response', ['responded_at' => now()]);
                Pipeline::move($offer->application, 'Withdrawn', null, 'Parent declined the offer');
            }
        });

        return redirect('/parent')->with('success', $data['decision'] === 'accept' ? __('ui.parent.offer_accepted_please_pay_the') : __('ui.parent.offer_declined'));
    }

    public function checkout(Invoice $invoice)
    {
        $this->ensureOwnsInvoice($invoice);
        $due = Finance::balanceDue($invoice);
        if (! $invoice->isOpen() || $due <= 0) {
            return redirect('/parent')->with('success', __('payments.already_paid'));
        }

        $driver = PaymentGateway::driver();
        if ($driver === 'null') {
            return redirect('/parent')->withErrors(['payment' => __('payments.configuration_pending')]);
        }
        if ($driver === 'hyperpay') {
            return $this->hyperPayCheckout($invoice, $due);
        }

        $attempt = PaymentAttempt::create([
            'invoice_id' => $invoice->id,
            'driver' => 'fake',
            'checkout_id' => 'FAKE-'.Str::ulid(),
            'amount_minor' => $due,
            'currency' => $invoice->currency,
        ]);

        return Inertia::render('Parent/FakeCheckout', [
            'invoice' => ['id' => $invoice->id, 'number' => $invoice->number, 'total' => Money::format($due, $invoice->currency)],
            'attempt' => $attempt->checkout_id,
            'payUrl' => '/parent/invoices/'.$invoice->id.'/pay',
        ]);
    }

    /**
     * Real card page when the school has HyperPay keys saved: creates a checkout for the amount
     * due now and records an attempt that the return URL must match.
     */
    private function hyperPayCheckout(Invoice $invoice, int $due)
    {
        $hp = PaymentGateway::hyperPay();
        $currency = $invoice->currency;
        $res = $hp->createCheckout($due, $currency, $invoice->number, Money::decimals($currency));
        if (! $res['ok']) {
            return redirect('/parent')->withErrors(['payment' => __('payments.unavailable')]);
        }

        PaymentAttempt::create([
            'invoice_id' => $invoice->id,
            'driver' => 'hyperpay',
            'checkout_id' => $res['checkout_id'],
            'amount_minor' => $due,
            'currency' => $currency,
        ]);

        return Inertia::render('Parent/HyperPayCheckout', [
            'invoice' => ['id' => $invoice->id, 'number' => $invoice->number, 'total' => Money::format($due, $currency)],
            'checkoutId' => $res['checkout_id'],
            'widgetUrl' => $hp->baseUrl().'/v1/paymentWidgets.js?checkoutId='.$res['checkout_id'],
            'returnUrl' => '/parent/invoices/'.$invoice->id.'/hyperpay-return',
        ]);
    }

    /** HyperPay sends the parent back here. The checkout must be one this server opened for this invoice. */
    public function hyperPayReturn(Request $request, Invoice $invoice)
    {
        $this->ensureOwnsInvoice($invoice);
        abort_unless(PaymentGateway::driver() === 'hyperpay', 404);
        $checkoutId = (string) $request->query('id', '');
        abort_if($checkoutId === '', 404);

        $attempt = PaymentAttempt::where('invoice_id', $invoice->id)->where('driver', 'hyperpay')->where('checkout_id', $checkoutId)->first();
        abort_if(! $attempt, 404);

        if ($attempt->status === 'Succeeded') {
            return redirect('/parent')->with('success', __('payments.paid'));
        }
        if ($attempt->status === 'Mismatch') {
            return redirect('/parent')->withErrors(['payment' => __('payments.mismatch')]);
        }

        $status = PaymentGateway::hyperPay()->paymentStatus($checkoutId);
        if (! $status['paid']) {
            // The attempt stays Pending so the parent can try again.
            return redirect('/parent')->withErrors(['payment' => __('payments.not_completed')]);
        }

        if (strtoupper((string) $status['currency']) !== $attempt->currency || $status['merchant_transaction_id'] !== $invoice->number || ! is_numeric($status['amount'])) {
            $attempt->update(['status' => 'Mismatch']);
            FailureLog::record('payments', 'HyperPay result does not match invoice', 'mismatch', ['attempt_id' => $attempt->id, 'invoice_id' => $invoice->id]);

            return redirect('/parent')->withErrors(['payment' => __('payments.mismatch')]);
        }

        // Record what the gateway confirmed, never the invoice total.
        $paid = Money::toMinor((string) $status['amount'], $attempt->currency);
        if ($paid !== (int) $attempt->amount_minor) {
            FailureLog::record('payments', 'Paid amount differs from amount asked', 'amount_mismatch', ['attempt_id' => $attempt->id, 'invoice_id' => $invoice->id, 'asked' => $attempt->amount_minor, 'paid' => $paid]);
        }

        $payment = $this->settle($invoice, $attempt, $paid, $status['payment_id'] ?? null);
        if (! $payment) {
            return redirect('/parent')->withErrors(['payment' => __('payments.already_paid')]);
        }

        $emailed = PaymentReceipts::email($payment);

        return redirect('/parent')->with('success', $emailed ? __('payments.paid_receipt_emailed') : __('payments.paid'));
    }

    /** Fake gateway return. Only an attempt this server opened can settle, and only once. */
    public function pay(Request $request, Invoice $invoice)
    {
        $this->ensureOwnsInvoice($invoice);
        abort_unless(PaymentGateway::driver() === 'fake', 404);
        $data = $request->validate(['result' => 'required|in:success,fail', 'attempt' => 'required|string|max:100']);

        $attempt = PaymentAttempt::where('invoice_id', $invoice->id)->where('driver', 'fake')->where('checkout_id', $data['attempt'])->first();
        abort_if(! $attempt, 404);

        if ($data['result'] === 'fail') {
            if ($attempt->status === 'Pending') {
                $attempt->update(['status' => 'Failed']);
            }

            return redirect('/parent')->withErrors(['payment' => __('payments.declined')]);
        }

        $payment = $this->settle($invoice, $attempt, (int) $attempt->amount_minor, $attempt->checkout_id);
        if (! $payment) {
            return redirect('/parent')->withErrors(['payment' => __('payments.already_paid')]);
        }

        $emailed = PaymentReceipts::email($payment);

        return redirect('/parent')->with('success', $emailed ? __('payments.paid_receipt_emailed') : __('payments.paid'));
    }

    /**
     * Records the payment for one attempt, once. Locks the invoice and the attempt so two
     * requests cannot both read the balance before either commits. Fake payments never exceed
     * what is owed now. HyperPay payments are recorded at the amount the gateway confirmed.
     */
    private function settle(Invoice $invoice, PaymentAttempt $attempt, int $amount, ?string $gatewayPaymentId = null): ?Payment
    {
        return DB::transaction(function () use ($invoice, $attempt, $amount, $gatewayPaymentId) {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            $locked = PaymentAttempt::whereKey($attempt->id)->lockForUpdate()->first();

            if ($locked->payment_id) {
                return Payment::find($locked->payment_id);
            }
            if ($locked->status !== 'Pending') {
                return null;
            }

            if ($locked->driver === 'fake') {
                $owed = CreditNotes::balance($lockedInvoice);
                if (! $lockedInvoice->isOpen() || $owed <= 0) {
                    return null;
                }
                $amount = min($amount, $owed);
            }

            $p = Finance::recordPayment($lockedInvoice, $amount, 'card', $locked->checkout_id, ['gateway_payment_id' => $gatewayPaymentId]);
            $locked->update(['status' => 'Succeeded', 'paid_minor' => $amount, 'payment_id' => $p->id]);

            return $p;
        });
    }

    public function message(Request $request)
    {
        $data = $request->validate(['application_id' => 'required|integer', 'body' => 'required|string|max:800']);
        $guardian = $request->user('parent');
        $app = Application::findOrFail($data['application_id']);
        abort_unless(\App\Services\ParentAccess::canSeeApplication($guardian, $app), 404);
        Messaging::receive('email', $app, $guardian->email, $data['body']);

        return redirect('/parent')->with('success', __('parent_portal.message_sent'));
    }

    /** The open correction request, with the asked fields and documents, for the portal. */
    private function correction(Application $a): ?array
    {
        $open = \App\Services\CorrectionRequests::openFor($a);
        if (! $open) {
            return null;
        }
        $labels = collect(\App\Services\CorrectionRequests::fieldsFor($a))->pluck('label', 'key');
        $answers = $a->answers ?? [];

        return [
            'id' => $open->id,
            'note' => $open->note,
            'fields' => collect($open->fields)->map(fn ($k) => ['key' => $k, 'label' => $labels[$k] ?? $k, 'value' => (string) ($answers[$k] ?? '')])->values(),
            'documents' => $a->documents->whereIn('id', array_keys($open->documents))->map(fn ($d) => [
                'id' => $d->id, 'type' => $d->documentType->name, 'uploaded' => $d->version > ($open->documents[$d->id] ?? PHP_INT_MAX),
            ])->values(),
        ];
    }

    private function checklist(Application $a): array
    {
        $req = Document::where('application_id', $a->id)->get();

        return $req->map(fn ($d) => ['item' => $d->documentType->name, 'done' => $d->status === 'Verified'])->values()->all();
    }

    /** A condition in the parent's language, with its due date. */
    private function conditionText($c): string
    {
        $text = app()->getLocale() === 'ar' && filled($c->text_ar) ? $c->text_ar : $c->text_en;

        return $c->due_on ? __('ui.parent.by', ['text' => $text, 'date' => $c->due_on->locale(app()->getLocale())->translatedFormat('d M Y')]) : $text;
    }

    private function nextStep(Application $a): string
    {
        return match ($a->stage) {
            'Application Started' => 'finish_application',
            'Documents Pending' => 'upload_documents',
            'Offer Sent' => 'review_offer',
            'Payment Pending' => 'pay_registration',
            'Enrolled' => 'enrolled',
            default => 'nothing',
        };
    }

    private function suggestGrade(Student $student): ?array
    {
        if (!$student->date_of_birth) {
            return null;
        }
        // Age on the next 1 September by default; a grade's curriculum can move the cut-off.
        $year = (int) now()->addYear()->format('Y');
        $grades = \App\Models\Grade::with('curriculum')->orderByDesc('sort_order')->get();
        $grade = $grades->first(fn ($g) => \App\Services\Curricula::fitsGrade($student->date_of_birth, $g, $year));

        return $grade ? ['id' => $grade->id, 'name' => $grade->name] : null;
    }

    private function ensureDocumentChecklist(Application $app): void
    {
        foreach (DocumentType::orderBy('id')->get() as $type) {
            Document::firstOrCreate(['application_id' => $app->id, 'document_type_id' => $type->id], ['file_name' => '(not uploaded)', 'status' => 'Pending']);
        }
    }

    private function ensureOwnsStudent(Student $student): void
    {
        abort_unless(\App\Services\Sis\SisPolicy::canSeeStudent(request()->user('parent'), $student), 404);
    }

    private function ensureOwnsOffer(Offer $offer): void
    {
        abort_unless(\App\Services\ParentAccess::canSeeApplication(request()->user('parent'), $offer->application), 404);
    }

    public function invoicePdf(Invoice $invoice)
    {
        $this->ensureOwnsInvoice($invoice);

        return \App\Services\Pdf::render('pdf.invoice', \App\Services\InvoicePdf::data($invoice), $invoice->number.'.pdf');
    }

    private function ensureOwnsInvoice(Invoice $invoice): void
    {
        abort_unless(\App\Services\ParentAccess::canSeeInvoice(request()->user('parent'), $invoice), 404);
    }
}
