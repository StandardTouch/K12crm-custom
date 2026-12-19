@extends('pdf.layout')

@section('content')
    @foreach($sections as $t)
        <div dir="{{ $t['dir'] }}" lang="{{ $t['lang'] }}" style="{{ $loop->first ? '' : 'margin-top: 24px; border-top: 1px solid #ccc; padding-top: 16px;' }}">
            <h2>{{ $t['labels']['title'] }}</h2>
            <table>
                <tr><th style="width: 35%">{{ $t['labels']['number'] }}</th><td>{{ $receipt->receipt_number }}</td></tr>
                <tr><th>{{ $t['labels']['date'] }}</th><td>{{ $receipt->paid_at->format('d M Y') }}</td></tr>
                <tr><th>{{ $t['labels']['student'] }}</th><td>{{ \App\Services\Pdf::shape($student) }}</td></tr>
                <tr><th>{{ $t['labels']['invoice'] }}</th><td>{{ $invoiceNumber }}</td></tr>
                <tr><th>{{ $t['labels']['method'] }}</th><td>{{ $t['labels']['methods'][$receipt->method] ?? $receipt->method }}</td></tr>
                @if($vatNumber)<tr><th>{{ $t['labels']['vat_number'] }}</th><td>{{ $vatNumber }}</td></tr>@endif
            </table>
            <table>
                <tr><th>{{ $t['labels']['amount'] }}</th><td class="num"><strong>{{ $money($receipt->amount_minor) }}</strong></td></tr>
                <tr><th>{{ $t['labels']['vat_included'] }} ({{ $vatRate }}%)</th><td class="num">{{ $money($vatIncluded) }}</td></tr>
                <tr><th>{{ $t['labels']['invoice_total'] }}</th><td class="num">{{ $money($invoiceTotal) }}</td></tr>
                <tr><th>{{ $t['labels']['paid_to_date'] }}</th><td class="num">{{ $money($paidToDate) }}</td></tr>
                <tr><th>{{ $t['labels']['balance'] }}</th><td class="num">{{ $money($balance) }}</td></tr>
            </table>
        </div>
    @endforeach
@endsection
