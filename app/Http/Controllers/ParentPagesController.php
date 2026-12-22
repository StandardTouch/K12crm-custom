<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\ReenrolmentRecord;
use App\Models\Ticket;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/** Parent portal pages for re-enrolment, fees and support. Each one shows only the family's own records. */
class ParentPagesController extends Controller
{
    public function reenrolment(Request $request)
    {
        $family = $request->user('parent')->family_id;
        $records = ReenrolmentRecord::where('family_id', $family)->whereIn('student_id', $request->user('parent')->visibleStudentIds())->with(['student:id,first_name', 'cycle:id,academic_year,deposit_minor,status,opens_on,closes_on', 'invoice:id,number,status'])->get();

        return Inertia::render('Parent/Reenrolment', [
            'schoolName' => Tenant::school()->name,
            'records' => $records->map(fn ($r) => [
                'id' => $r->id, 'student' => $r->student->first_name, 'year' => \App\Support\YearLabel::format($r->cycle->academic_year),
                'status' => $r->status, 'open' => $r->cycle->acceptsAnswers(),
                'closes' => $r->cycle->closes_on?->format('d M Y'),
                'invoice' => $r->invoice ? ['id' => $r->invoice->id, 'number' => $r->invoice->number, 'status' => $r->invoice->status, 'payable' => $r->invoice->isOpen()] : null,
                'deposit' => Money::format((int) $r->cycle->deposit_minor, Tenant::school()->currency),
            ])->values(),
        ]);
    }

    public function fees(Request $request)
    {
        $family = $request->user('parent')->family_id;
        $school = Tenant::school();
        $invoices = Invoice::where('family_id', $family)->whereIn('student_id', $request->user('parent')->visibleStudentIds())
            ->with(['student:id,first_name', 'installments'])->latest('id')->get();
        $online = \App\Services\Payments\PaymentGateway::driver() !== 'null';

        return Inertia::render('Parent/Fees', [
            'schoolName' => $school->name,
            'paymentsPending' => ! $online,
            'invoices' => $invoices->map(function ($i) use ($online) {
                $due = \App\Services\Finance::balanceDue($i);

                return [
                'id' => $i->id, 'number' => $i->number, 'child' => $i->student?->first_name,
                'kind' => $i->kind,
                'due' => $i->due_on?->format('d M Y'),
                'pdf' => '/parent/invoices/'.$i->id.'/pdf',
                'status' => $i->status, 'total' => Money::format((int) $i->total_minor, $i->currency),
                'balance' => Money::format(\App\Services\CreditNotes::balance($i), $i->currency),
                'dueNow' => Money::format($due, $i->currency),
                'payable' => $online && $i->isOpen() && $due > 0,
                'plan' => $i->installments->map(fn ($p) => [
                    'sequence' => $p->sequence, 'due' => $p->due_on->format('d M Y'),
                    'amount' => Money::format((int) $p->amount_minor, $i->currency), 'status' => $p->status,
                ])->values(),
                ];
            })->values(),
        ]);
    }

    /** How the school should reach the family. Only channels with a contact detail can be chosen. */
    public function preferences(Request $request)
    {
        $family = $request->user('parent')->family;

        return Inertia::render('Parent/Preferences', [
            'schoolName' => Tenant::school()->name,
            'channel' => $family->preferred_channel,
            'hasPhone' => (bool) $family->primary_phone,
            'hasEmail' => (bool) $family->primary_email,
        ]);
    }

    public function savePreferences(Request $request)
    {
        $family = $request->user('parent')->family;
        $data = $request->validate(['preferred_channel' => 'required|in:whatsapp,sms,email']);
        $needsPhone = in_array($data['preferred_channel'], ['whatsapp', 'sms'], true);
        if ($needsPhone && ! $family->primary_phone) {
            return back()->withErrors(['preferred_channel' => 'Add a phone number at the school first.']);
        }
        if (! $needsPhone && ! $family->primary_email) {
            return back()->withErrors(['preferred_channel' => 'Add an email address at the school first.']);
        }

        $family->update(['preferred_channel' => $data['preferred_channel']]);

        return back()->with('success', 'Saved. We will use this from now on.');
    }

    public function tickets(Request $request)
    {
        $family = $request->user('parent')->family_id;
        $tickets = Ticket::where('family_id', $family)->with('messages')->latest('id')->get();

        return Inertia::render('Parent/Tickets', [
            'schoolName' => Tenant::school()->name,
            'tickets' => $tickets->map(fn (Ticket $t) => [
                'id' => $t->id, 'ref' => $t->ref_no, 'subject' => $t->subject, 'status' => $t->status,
                'resolved' => (bool) $t->resolved_at, 'rated' => $t->survey()->exists(),
                'messages' => $t->messages->map(fn ($m) => ['author' => $m->author_type, 'body' => $m->body, 'at' => $m->created_at->format('d M H:i')])->values(),
            ])->values(),
            'categories' => Ticket::CATEGORIES,
        ]);
    }

    /** Parent: change the password used to sign in to the parent portal. */
    public function password(Request $request)
    {
        return Inertia::render('Parent/Password', [
            'schoolName' => Tenant::school()->name,
        ]);
    }

    /**
     * Changes the password for every school where this email signs in with the current
     * password, so the parent keeps the same password across their schools.
     */
    public function savePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string|max:100',
            'password' => 'required|string|min:8|max:100|confirmed',
        ]);

        $me = $request->user('parent');
        if (! $me->password || ! Hash::check($data['current_password'], $me->password)) {
            return back()->withErrors(['current_password' => 'wrongCurrent']);
        }

        Guardian::withoutGlobalScopes()
            ->where('email', $me->email)
            ->get()
            ->filter(fn ($g) => $g->password && Hash::check($data['current_password'], $g->password))
            ->each(fn ($g) => $g->update(['password' => Hash::make($data['password'])]));

        return back()->with('success', 'saved');
    }
}
