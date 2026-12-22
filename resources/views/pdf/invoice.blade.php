@extends('pdf.layout')

@section('content')
    @foreach($sections as $t)
        <div dir="{{ $t['dir'] }}" lang="{{ $t['lang'] }}" style="{{ $loop->first ? '' : 'margin-top: 24px; border-top: 1px solid #ccc; padding-top: 16px;' }}">
            <h2>{{ \App\Services\Pdf::shape($t['labels'][$isTax ? 'title_tax' : 'title']) }}</h2>
            <table>
                <tr><th style="width: 35%">{{ \App\Services\Pdf::shape($t['labels']['number']) }}</th><td>{{ $invoice->number }}</td></tr>
                <tr><th>{{ \App\Services\Pdf::shape($t['labels']['issued']) }}</th><td>{{ $invoice->issued_at?->format('d M Y') }}</td></tr>
                @if($invoice->due_on)<tr><th>{{ \App\Services\Pdf::shape($t['labels']['due']) }}</th><td>{{ $invoice->due_on->format('d M Y') }}</td></tr>@endif
                <tr><th>{{ \App\Services\Pdf::shape($t['labels']['seller']) }}</th><td>{{ \App\Services\Pdf::shape(implode(', ', array_filter([$school->name, $school->city ?? null, $school->country ?? null]))) }}</td></tr>
                @if($vatNumber)<tr><th>{{ \App\Services\Pdf::shape($t['labels']['vat_number']) }}</th><td>{{ $vatNumber }}</td></tr>@endif
                <tr><th>{{ \App\Services\Pdf::shape($t['labels']['family']) }}</th><td>{{ \App\Services\Pdf::shape($family) }}</td></tr>
                <tr><th>{{ \App\Services\Pdf::shape($t['labels']['student']) }}</th><td>{{ \App\Services\Pdf::shape($student) }}</td></tr>
            </table>
            <table>
                <tr>
                    @foreach(['description', 'vat_status', 'net', 'vat_rate', 'vat', 'line_total'] as $k)<th>{{ \App\Services\Pdf::shape($t['labels'][$k]) }}</th>@endforeach
                </tr>
                @foreach($lines as $line)
                    <tr>
                        <td>{{ \App\Services\Pdf::shape(\App\Support\LineText::show($line->description)) }}</td>
                        <td>{{ \App\Services\Pdf::shape($t['labels'][$line->taxable ? 'taxable' : 'exempt']) }}</td>
                        <td class="num">{{ $money((int) $line->amount_minor) }}</td>
                        <td class="num">{{ $line->taxable ? $vatRate : 0 }}%</td>
                        <td class="num">{{ $money($lineVat[$line->id]) }}</td>
                        <td class="num">{{ $money((int) $line->amount_minor + $lineVat[$line->id]) }}</td>
                    </tr>
                @endforeach
            </table>
            <table>
                <tr><th>{{ \App\Services\Pdf::shape($t['labels']['subtotal']) }}</th><td class="num">{{ $money((int) $invoice->subtotal_minor) }}</td></tr>
                @if($discount)<tr><th>{{ \App\Services\Pdf::shape($t['labels']['discount']) }}</th><td class="num">{{ $money(-$discount) }}</td></tr>@endif
                <tr><th>{{ \App\Services\Pdf::shape($t['labels']['vat_total']) }}</th><td class="num">{{ $money((int) $invoice->vat_minor) }}</td></tr>
                @if($credit)<tr><th>{{ \App\Services\Pdf::shape($t['labels']['credit']) }}</th><td class="num">{{ $money($credit) }}</td></tr>@endif
                <tr><th>{{ \App\Services\Pdf::shape($t['labels']['total']) }}</th><td class="num"><strong>{{ $money((int) $invoice->total_minor) }}</strong></td></tr>
                <tr><th>{{ \App\Services\Pdf::shape($t['labels']['paid']) }}</th><td class="num">{{ $money($paid) }}</td></tr>
                <tr><th>{{ \App\Services\Pdf::shape($t['labels']['balance']) }}</th><td class="num">{{ $money($balance) }}</td></tr>
            </table>
        </div>
    @endforeach
@endsection
