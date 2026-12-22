@extends('pdf.layout')

@section('content')
    <h2>Credit note {{ $note->number }}</h2>
    <table>
        <tr><th style="width: 30%">Against invoice</th><td>{{ $note->invoice->number }}</td></tr>
        <tr><th>Student</th><td>{{ \App\Services\Pdf::shape($note->invoice->student?->fullName()) }}</td></tr>
        <tr><th>Issued</th><td>{{ $note->issued_at->format('d M Y') }}</td></tr>
        @if($vatNumber)<tr><th>VAT number</th><td>{{ $vatNumber }}</td></tr>@endif
        <tr><th>Reason</th><td>{{ \App\Services\Pdf::shape($note->reason) }}</td></tr>
    </table>

    <h3>Lines</h3>
    <table>
        <tr><th>Description</th><th class="num">Amount ({{ $currency }})</th></tr>
        @foreach($note->lines as $line)
            <tr><td>{{ \App\Services\Pdf::shape(\App\Support\LineText::show($line->description)) }}</td><td class="num">{{ $money($line->amount_minor) }}</td></tr>
        @endforeach
        <tr><th>Subtotal</th><td class="num">{{ $money($note->subtotal_minor) }}</td></tr>
        <tr><th>VAT ({{ $vatRate }}%)</th><td class="num">{{ $money($note->vat_minor) }}</td></tr>
        <tr><th>Total credited</th><td class="num"><strong>{{ $money($note->total_minor) }}</strong></td></tr>
    </table>
@endsection
