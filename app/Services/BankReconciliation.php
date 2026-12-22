<?php

namespace App\Services;

use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bank statement lines (CSV: date, amount, reference) matched to unpaid invoices.
 *
 * A line matches an invoice automatically only when its reference contains that invoice's number,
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
        $seen = [];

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
            // Identical lines in one file are separate transfers. The first keeps the plain hash.
            $base = implode('|', [$date, $minor, (string) $reference]);
            $n = $seen[$base] = ($seen[$base] ?? -1) + 1;
            $fingerprint = hash('sha256', $n === 0 ? $base : $base.'|'.$n);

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

        $candidates = Invoice::open()->get()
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
        return self::allocate($line, [['invoice_id' => $invoice->id, 'amount_minor' => $amountMinor]])->first();
    }

    /**
     * Splits one bank line across invoices of one family. The parts must add up to the line exactly.
     *
     * @param  list<array{invoice_id: int, amount_minor: int}>  $allocations
     * @return Collection<int, Payment>
     */
    public static function allocate(BankTransaction $line, array $allocations): Collection
    {
        return DB::transaction(function () use ($line, $allocations) {
            $line = BankTransaction::whereKey($line->id)->lockForUpdate()->firstOrFail();
            abort_unless($line->status === 'Unmatched', 422, __('finance.line_not_open'));

            $total = ['amount' => Tenant::school()->formatMoney($line->amount_minor)];
            $ids = array_column($allocations, 'invoice_id');
            abort_if(collect($allocations)->contains(fn ($a) => $a['amount_minor'] < 1), 422, __('finance.allocation_total', $total));
            abort_unless(array_sum(array_column($allocations, 'amount_minor')) === (int) $line->amount_minor, 422, __('finance.allocation_total', $total));
            abort_if(count($ids) !== count(array_unique($ids)), 422, __('finance.allocation_twice'));

            $invoices = Invoice::whereIn('id', $ids)->with('application')->lockForUpdate()->get()->keyBy('id');
            abort_if($invoices->count() !== count($ids), 404);
            abort_if($invoices->pluck('application.family_id')->unique()->count() > 1, 422, __('finance.allocation_family'));
            foreach ($allocations as $a) {
                $invoice = $invoices[$a['invoice_id']];
                abort_unless($invoice->isOpen(), 422, __('finance.invoice_not_open'));
                abort_if($a['amount_minor'] > CreditNotes::balance($invoice), 422, __('finance.allocation_over', ['number' => $invoice->number]));
            }

            $payments = collect($allocations)->map(fn ($a) => Finance::recordPayment(
                $invoices[$a['invoice_id']], $a['amount_minor'], 'bank_transfer', 'bank:'.$line->id.':'.$a['invoice_id']
            ));
            $line->update(['status' => 'Matched', 'invoice_id' => $allocations[0]['invoice_id'], 'payment_id' => $payments->first()->id]);
            InvoiceHistory::record($line, 'status', 'Unmatched', 'Matched');

            return $payments;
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
