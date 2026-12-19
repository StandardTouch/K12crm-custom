<?php

namespace App\Services;

use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Bank statement lines (CSV: date, amount, reference) matched to unpaid invoices.
 *
 * A line matches an invoice only when its reference contains that invoice's number,
 * the invoice is the only open one that does, and the amount equals the balance exactly.
 * Anything else stays Unmatched for a person to match or ignore. Re-importing a file
 * never creates a second line, because each line has a fingerprint per school.
 */
class BankReconciliation
{
    /** @return array{imported: int, duplicates: int, skipped: int, matched: int} */
    public static function import(string $csv): array
    {
        $school = Tenant::school();
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csv);
        rewind($handle);

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), fgetcsv($handle) ?: []);
        $column = fn (array $names) => collect($names)->map(fn ($n) => array_search($n, $header, true))->first(fn ($i) => $i !== false);

        $dateCol = $column(['date', 'txn_date', 'value date']);
        $amountCol = $column(['amount', 'credit']);
        $refCol = $column(['reference', 'ref', 'description', 'details']);

        if ($dateCol === null || $amountCol === null) {
            fclose($handle);
            abort(422, 'The file needs a date column and an amount column.');
        }

        $stats = ['imported' => 0, 'duplicates' => 0, 'skipped' => 0, 'matched' => 0];
        $created = [];

        while (($cells = fgetcsv($handle)) !== false) {
            $date = self::date($cells[$dateCol] ?? '');
            $amount = self::amount($cells[$amountCol] ?? '');
            $reference = $refCol === null ? null : (trim((string) ($cells[$refCol] ?? '')) ?: null);

            // Credits only: debits, zero and unreadable lines are not customer payments.
            if ($date === null || $amount === null || $amount <= 0) {
                $stats['skipped']++;
                continue;
            }

            $minor = Money::toMinor((string) $amount, $school->currency);
            $fingerprint = hash('sha256', implode('|', [$date, $minor, (string) $reference]));

            if (BankTransaction::where('fingerprint', $fingerprint)->exists()) {
                $stats['duplicates']++;
                continue;
            }

            $created[] = BankTransaction::create([
                'txn_date' => $date, 'amount_minor' => $minor, 'reference' => $reference, 'fingerprint' => $fingerprint,
                'status' => 'Unmatched',
            ]);
            $stats['imported']++;
        }

        fclose($handle);

        foreach ($created as $line) {
            if (self::autoMatch($line)) {
                $stats['matched']++;
            }
        }

        return $stats;
    }

    public static function autoMatch(BankTransaction $line): bool
    {
        if ($line->status !== 'Unmatched' || ! $line->reference) {
            return false;
        }

        $candidates = Invoice::where('status', 'Unpaid')->get()
            ->filter(fn ($i) => stripos($line->reference, $i->number) !== false);

        if ($candidates->count() !== 1) {
            return false;
        }

        $invoice = $candidates->first();
        if (CreditNotes::balance($invoice) !== $line->amount_minor) {
            return false;
        }

        self::match($line, $invoice, $line->amount_minor);

        return true;
    }

    public static function match(BankTransaction $line, Invoice $invoice, int $amountMinor): Payment
    {
        if ($line->status !== 'Unmatched') {
            abort(422, 'This line is already matched or ignored.');
        }
        if ($invoice->status !== 'Unpaid') {
            abort(422, 'That invoice is not open for payment.');
        }
        // The whole line must go to one invoice, so no money is left unallocated.
        if ($amountMinor !== $line->amount_minor) {
            abort(422, 'The amount must equal the bank line.');
        }
        if ($amountMinor > CreditNotes::balance($invoice)) {
            abort(422, 'The amount is more than the invoice balance.');
        }

        return DB::transaction(function () use ($line, $invoice, $amountMinor) {
            $payment = Finance::recordPayment($invoice, $amountMinor, 'bank_transfer', 'bank:'.$line->id);
            $line->update(['status' => 'Matched', 'invoice_id' => $invoice->id, 'payment_id' => $payment->id]);

            return $payment;
        });
    }

    /** Daily: tries to match every line that is still open. */
    public static function autoMatchAll(): int
    {
        $matched = 0;
        BankTransaction::where('status', 'Unmatched')->get()->each(function ($line) use (&$matched) {
            if (self::autoMatch($line)) {
                $matched++;
            }
        });

        return $matched;
    }

    private static function date(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($raw)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function amount(string $raw): ?string
    {
        $clean = str_replace([',', ' '], '', trim($raw));

        return is_numeric($clean) ? $clean : null;
    }
}
