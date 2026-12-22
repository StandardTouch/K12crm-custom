<?php

namespace App\Http\Controllers;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Services\CreditNotes;
use App\Services\Pdf;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;

class CreditNoteController extends Controller
{
    public function store(Request $request, Invoice $invoice)
    {
        $this->must('invoices.edit');
        $data = $request->validate([
            'reason' => 'required|string|max:300',
            'lines' => 'required|array|min:1|max:20',
            'lines.*.description' => 'required|string|max:200',
            'lines.*.amount' => 'required|numeric|min:0.01|max:100000000',
        ]);
        $currency = Tenant::school()->currency;
        $lines = collect($data['lines'])->map(fn ($l) => [
            'description' => $l['description'], 'amount_minor' => Money::toMinor((string) $l['amount'], $currency),
        ])->all();

        $note = CreditNotes::issue($invoice, $data['reason'], $lines, $request->user()->id);

        return $this->ok(__('ui.finance.credit_note_issued', ['number' => $note->number]));
    }

    public function pdf(CreditNote $creditNote)
    {
        $this->must('invoices.view');
        $creditNote->loadMissing('lines', 'invoice.student');
        $school = Tenant::school();

        return Pdf::render('pdf.credit-note', [
            'note' => $creditNote,
            'currency' => $school->currency,
            'money' => fn (int $minor) => $school->formatMoney($minor),
            'vatNumber' => $school->settings['vat_number'] ?? null,
            'vatRate' => $school->vat_basis_points / 100,
        ], $creditNote->number.'.pdf');
    }
}
