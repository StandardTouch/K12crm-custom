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
            ->where('status', 'Unpaid')->get();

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

        return [[0, $invoice->issued_at->copy()->setTimezone($tz)->startOfDay()->addDays(self::TERM_DAYS)]];
    }

    private static function remind(Invoice $invoice, $application, $family, int $sequence, Carbon $due, string $label): int
    {
        $balance = CreditNotes::balance($invoice);
        if ($balance <= 0) {
            return 0;
        }

        $channel = AppointmentReminders::channelFor($family);
        $to = $channel === 'email' ? $family->primary_email : $family->primary_phone;
        if (! $to) {
            return 0;
        }

        $amount = Tenant::school()->formatMoney($balance);
        $student = $application->student->fullName();
        $date = $due->format('d M Y');
        $late = $label === 'due+7';

        if ($late) {
            $subject = 'Overdue invoice '.$invoice->number;
            $body = "Hello, invoice {$invoice->number} for {$student} was due on {$date}, and {$amount} is still outstanding. "
                ."Please pay from the parent portal, or reply to this message and we will help.\n\n"
                ."مرحبًا، الفاتورة {$invoice->number} الخاصة بـ {$student} كان موعد استحقاقها {$date}، ولا يزال مبلغ {$amount} غير مسدد. "
                .'يرجى السداد من بوابة ولي الأمر، أو الرد على هذه الرسالة لنساعدكم.';
        } else {
            $subject = 'Payment reminder '.$invoice->number;
            $body = "Hello, a reminder that {$amount} is due for {$student} on {$date} (invoice {$invoice->number}). "
                ."You can pay from the parent portal, or reply to this message if you need help.\n\n"
                ."مرحبًا، تذكير بأن مبلغ {$amount} مستحق عن {$student} بتاريخ {$date} (الفاتورة {$invoice->number}). "
                .'يمكنكم الدفع من بوابة ولي الأمر، أو الرد على هذه الرسالة إن احتجتم إلى مساعدة.';
        }

        $key = "pay-reminder:{$invoice->id}:{$sequence}:{$label}:{$channel}";

        return Messaging::send($channel, $application, $to, $subject, $body, $key) ? 1 : 0;
    }
}
