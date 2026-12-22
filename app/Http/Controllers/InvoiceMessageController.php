<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Messaging;
use Illuminate\Http\Request;

/** "Message family" from an invoice row. */
class InvoiceMessageController extends Controller
{
    public function store(Request $request, Invoice $invoice)
    {
        $this->must('invoices.view');
        $this->must('inbox.create');
        $data = $request->validate(['channel' => 'required|in:email,sms,whatsapp', 'body' => 'required|string|max:1000']);
        $family = $invoice->family;
        $to = $data['channel'] === 'email' ? $family?->primary_email : $family?->primary_phone;
        if (! $to) {
            return back()->withErrors(['channel' => __('finance.no_contact')]);
        }
        Messaging::send($data['channel'], $invoice, $to, __('finance.message_subject', ['number' => $invoice->number]), $data['body'], null, $request->user()->id);

        return $this->ok(__('finance.message_sent'));
    }
}
