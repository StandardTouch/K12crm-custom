<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\Tenant;
use Carbon\Carbon;

/**
 * Payment reminders for unpaid invoices: 3 days before the due date, on the due date, and 7 days after.
 *
 * Due dates: an instalment plan uses its own instalment dates. A single invoice is due
 * TERM_DAYS after it was issued. Reminders stop as soon as the invoice is paid (the run
 * only looks at unpaid invoices), and the idempotency key stops a repeat run from
 * sending the same reminder twice.
 */
class PaymentReminders
{
    public const TERM_DAYS = 14;

    /** days relative to the due date => label used in the idempotency key */
    public const OFFSETS = [-3 => 'due-3', 0 => 'due', 7 => 'due+7'];

    /** @return int reminders sent */
    public static function run(?Carbon $today = null): int
    {
        $school = Tenant::school();
        $tz = $school->timezone;
        $today = ($today ?? now($tz))->copy()->setTimezone($tz)->startOfDay();
        $sent = 0;

        $invoices = Invoice::with(['application.student', 'application.family', 'installments'])
            ->open()->get();

        foreach ($invoices as $invoice) {
            $application = $invoice->application;
            $family = $application?->family;
            if (! $family) {
                continue;
            }

            foreach (self::dueDates($invoice, $tz) as [$sequence, $due]) {
                foreach (self::OFFSETS as $days => $label) {
                    if ($due->copy()->addDays($days)->toDateString() !== $today->toDateString()) {
                        continue;
                    }
                    $sent += self::remind($invoice, $application, $family, $sequence, $due, $label);
                }
            }
        }

        return $sent;
    }

    /** @return array<int, array{0: int, 1: Carbon}> sequence (0 for a single invoice) and due date */
    public static function dueDates(Invoice $invoice, string $tz): array
    {
        $open = $invoice->installments->where('status', '!=', 'Paid');

        if ($open->isNotEmpty()) {
            return $open->map(fn ($i) => [$i->sequence, Carbon::parse($i->due_on->toDateString(), $tz)->startOfDay()])->values()->all();
        }

        if ($invoice->due_on) {
            return [[0, Carbon::parse($invoice->due_on->toDateString(), $tz)->startOfDay()]];
        }

        return [[0, $invoice->issued_at->copy()->setTimezone($tz)->startOfDay()->addDays(self::TERM_DAYS)]];
    }

    private static function remind(Invoice $invoice, $application, $family, int $sequence, Carbon $due, string $label): int
    {
        $balance = CreditNotes::balance($invoice);
        if ($balance <= 0) {
            return 0;
        }

        $preferred = AppointmentReminders::channelFor($family);
        $key = $label === 'due+7' ? 'payment.reminder.overdue' : 'payment.reminder.due';
        $channel = MessageTemplates::channelFor($key, $preferred, $family);
        $to = $channel === 'email' ? $family->primary_email : $family->primary_phone;
        if (! $to) {
            return 0;
        }

        $message = MessageTemplates::render($key, [
            'family.name' => $family->name,
            'student.name' => $application->student->fullName(),
            'school.name' => Tenant::school()->name,
            'invoice.number' => $invoice->number,
            'invoice.balance' => Tenant::school()->formatMoney($balance),
            'invoice.due_date' => $due->format('d M Y'),
        ], ['en', 'ar']);

        $idemKey = "pay-reminder:{$invoice->id}:{$sequence}:{$due->toDateString()}:{$label}:{$channel}";

        return Messaging::send($channel, $application, $to, $message['subject'], $message['body'], $idemKey, purpose: Messaging::TRANSACTIONAL) ? 1 : 0;
    }
}
