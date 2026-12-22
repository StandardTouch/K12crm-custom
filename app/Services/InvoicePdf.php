<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use App\Support\Tenant;

/** Data for the invoice PDF: one page, English then Arabic. Pending and rejected discounts are not printed. */
class InvoicePdf
{
    public static function data(Invoice $invoice): array
    {
        $school = Tenant::school();
        $invoice->loadMissing(['student', 'family']);
        $lines = $invoice->lines()->applied()->orderBy('id')->get();
        $vatNumber = $school->settings['vat_number'] ?? null;

        return [
            'sections' => collect(['en', 'ar'])->map(fn ($l) => ['lang' => $l, 'dir' => $l === 'ar' ? 'rtl' : 'ltr', 'labels' => trans('invoices', [], $l)])->all(),
            'school' => $school,
            'invoice' => $invoice,
            'lines' => $lines,
            'lineVat' => InvoiceBuilder::allocateVat($lines, (int) $invoice->vat_minor, (int) $school->vat_basis_points),
            'isTax' => $vatNumber && $invoice->vat_minor > 0,
            'vatNumber' => $vatNumber,
            'vatRate' => $school->vat_basis_points / 100,
            'student' => (string) $invoice->student?->fullName(),
            'family' => (string) $invoice->family?->name,
            'money' => fn (int $m) => Money::format($m, $invoice->currency),
            'paid' => Finance::paidNet($invoice),
            'balance' => CreditNotes::balance($invoice),
            'discount' => -(int) $lines->where('kind', 'discount')->sum('amount_minor'),
            'credit' => (int) $lines->where('kind', 'deposit_credit')->sum(fn ($l) => $l->amount_minor - (int) $l->vat_minor),
        ];
    }
}
