<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\CreditNotes;
use App\Services\Finance;
use App\Services\Pdf;
use App\Services\Receipts;
use App\Support\Tenant;
use Illuminate\Http\Request;

class ReceiptController extends Controller
{
    public function show(Payment $payment)
    {
        $this->must('payments.view');

        return $this->render($payment);
    }

    public function parent(Request $request, Payment $payment)
    {
        abort_unless(\App\Services\ParentAccess::canSeeApplication($request->user('parent'), $payment->invoice?->application), 404);

        return $this->render($payment);
    }

    private function render(Payment $payment)
    {
        abort_unless(in_array($payment->status, Payment::REFUNDABLE, true), 404);

        $payment->load('invoice.application.student');
        $invoice = $payment->invoice;
        $school = Tenant::school();
        $number = Receipts::numberFor($payment);

        // One page, English then Arabic, so either reader can use the same receipt.
        $sections = collect(['en', 'ar'])->map(fn ($lang) => [
            'lang' => $lang,
            'dir' => $lang === 'ar' ? 'rtl' : 'ltr',
            'labels' => trans('receipts', [], $lang),
        ])->all();

        return Pdf::render('pdf.receipt', [
            'sections' => $sections,
            'receipt' => $payment,
            'student' => $invoice->application->student->fullName(),
            'invoiceNumber' => $invoice->number,
            'money' => fn (int $minor) => $school->formatMoney($minor),
            'vatNumber' => $school->settings['vat_number'] ?? null,
            'vatRate' => $school->vat_basis_points / 100,
            'vatIncluded' => Receipts::vatIncluded($payment),
            'invoiceTotal' => $invoice->total_minor,
            'paidToDate' => Finance::paidNet($invoice),
            'balance' => CreditNotes::balance($invoice),
        ], $number.'.pdf');
    }
}
