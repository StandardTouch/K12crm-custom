<?php

namespace App\Services;

use App\Models\Family;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A family statement: invoices (debits), credit notes and payments (credits),
 * refunds (debits again), and a running balance. Amounts are in minor units.
 */
class Statements
{
    private const ORDER = ['invoice' => 1, 'credit_note' => 2, 'payment' => 3, 'refund' => 4];

    public static function forFamily(Family $family, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?array $studentIds = null): array
    {
        $entries = self::entries($family, $studentIds);

        $opening = 0;
        $rows = [];
        $running = 0;

        foreach ($entries as $e) {
            $running += $e['debit'] - $e['credit'];

            if ($from && $e['at']->lt($from->copy()->startOfDay())) {
                $opening = $running;
                continue;
            }
            if ($to && $e['at']->gt($to->copy()->endOfDay())) {
                continue;
            }

            $rows[] = $e + ['balance' => $running];
        }

        return [
            'opening' => $opening,
            'rows' => $rows,
            'closing' => $running,
        ];
    }

    /** @return Collection<int, array> */
    private static function entries(Family $family, ?array $studentIds = null): Collection
    {
        $invoices = Invoice::with(['application.student', 'creditNotes', 'payments', 'refunds.payment'])
            ->whereHas('application', fn ($q) => $q->where('family_id', $family->id))
            ->when($studentIds !== null, fn ($q) => $q->whereHas('application', fn ($a) => $a->whereIn('student_id', $studentIds)))
            ->get();

        $entries = collect();

        foreach ($invoices as $inv) {
            $student = $inv->application->student->fullName();

            $entries->push(self::row($inv->issued_at, 'invoice', $inv->number, $student, $inv->total_minor, 0));

            foreach ($inv->creditNotes as $note) {
                $entries->push(self::row($note->issued_at, 'credit_note', $note->number, $note->reason, 0, $note->total_minor));
            }

            foreach ($inv->payments as $payment) {
                if (in_array($payment->status, Payment::COUNTED, true)) {
                    $entries->push(self::row($payment->paid_at ?? $payment->created_at, 'payment', $inv->number, $payment->method, 0, $payment->amount_minor));
                }
            }

            foreach ($inv->refunds as $refund) {
                $description = $refund->reason !== '' ? $refund->reason : (string) $refund->payment?->method;
                $entries->push(self::row($refund->refunded_at, 'refund', $inv->number, $description, $refund->amount_minor, 0));
            }
        }

        return $entries
            ->sortBy(fn ($e) => $e['at']->timestamp * 10 + self::ORDER[$e['type']])
            ->values();
    }

    private static function row($at, string $type, string $ref, string $description, int $debit, int $credit): array
    {
        return [
            'at' => $at,
            'type' => $type,
            'ref' => $ref,
            'description' => $description,
            'debit' => $debit,
            'credit' => $credit,
        ];
    }
}
