<?php

namespace App\Services;

use App\Models\DiscountRule;
use App\Models\Family;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Discounts and instalments. Amounts are always in minor units (fils, halalas, baisa),
 * and every split adds back to the exact total, so no money is lost to rounding.
 */
class Fees
{
    /**
     * Sibling discount for a student: the rule whose child_position matches the student's
     * place among the family's children (oldest first). Returns [percent_bp, rule|null].
     */
    public static function siblingDiscount(Student $student): array
    {
        $position = self::childPosition($student);
        $rule = DiscountRule::where('kind', 'sibling')->where('is_active', true)
            ->where('child_position', $position)->first();

        return [$rule?->percent_bp ?? 0, $rule];
    }

    /** 1 for the oldest child in the family, 2 for the next, and so on. */
    public static function childPosition(Student $student): int
    {
        $siblings = Student::where('family_id', $student->family_id)->orderBy('date_of_birth')->orderBy('id')->pluck('id');

        return ($siblings->search($student->id) ?? 0) + 1;
    }

    /** Applies a percentage discount to a subtotal. Rounds half up to the minor unit. */
    public static function applyPercent(int $subtotalMinor, int $percentBp): int
    {
        return (int) round($subtotalMinor * $percentBp / 10000, 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Splits a total into equal instalments. Any remainder goes on the last one, so the sum is exact.
     * @return array<int, array{sequence: int, due_on: string, amount_minor: int}>
     */
    public static function split(int $totalMinor, int $count, Carbon $firstDue, int $everyMonths = 1): array
    {
        if ($count < 1) {
            throw new \InvalidArgumentException('An instalment plan needs at least one instalment.');
        }
        $base = intdiv($totalMinor, $count);
        $remainder = $totalMinor - $base * $count;
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $rows[] = [
                'sequence' => $i,
                'due_on' => $firstDue->copy()->addMonthsNoOverflow(($i - 1) * $everyMonths)->toDateString(),
                'amount_minor' => $base + ($i === $count ? $remainder : 0),
            ];
        }

        return $rows;
    }

    /** Saves a plan for an unpaid invoice. Refuses to replace one that already has payments. */
    public static function planFor(Invoice $invoice, int $count, Carbon $firstDue, int $everyMonths = 1): array
    {
        return DB::transaction(function () use ($invoice, $count, $firstDue, $everyMonths) {
            if ($invoice->status !== 'Unpaid') {
                abort(422, __('finance.plan_open_only'));
            }
            if ($invoice->payments()->whereIn('status', Payment::COUNTED)->exists()) {
                abort(422, __('finance.plan_locked'));
            }
            $old = Installment::where('invoice_id', $invoice->id)->count();
            Installment::where('invoice_id', $invoice->id)->delete();
            $rows = self::split(CreditNotes::balance($invoice), $count, $firstDue, $everyMonths);
            foreach ($rows as $row) {
                Installment::create($row + ['invoice_id' => $invoice->id, 'status' => 'Due']);
            }
            InstalmentPayments::sync($invoice);
            InvoiceHistory::record($invoice, 'plan', (string) $old, (string) $count);

            return $rows;
        });
    }

    /** Takes an amount off the plan, starting with the last instalment not yet paid. */
    public static function shrinkPlan(Invoice $invoice, int $byMinor): void
    {
        $rows = Installment::where('invoice_id', $invoice->id)->where('status', '!=', 'Paid')->orderByDesc('sequence')->get();
        foreach ($rows as $row) {
            if ($byMinor <= 0) {
                break;
            }
            $cut = min((int) $row->amount_minor, $byMinor);
            if ($cut === (int) $row->amount_minor) {
                $row->delete();
            } else {
                $row->update(['amount_minor' => $row->amount_minor - $cut]);
            }
            $byMinor -= $cut;
        }
        InstalmentPayments::sync($invoice);
    }

    /** Marks instalments past their due date as overdue. Run daily. */
    public static function markOverdue(): int
    {
        $late = Installment::where('status', 'Due')->where('due_on', '<', now()->toDateString())->get();
        foreach ($late as $installment) {
            $installment->update(['status' => 'Overdue']);
            InvoiceHistory::record($installment, 'status', 'Due', 'Overdue');
            Automation::fire('invoice.overdue', $installment, ['event' => 'overdue']);
        }

        return $late->count();
    }
}
