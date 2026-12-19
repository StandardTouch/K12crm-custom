@extends('pdf.layout')

@section('content')
    <h2>{{ __('statements.title') }}</h2>
    <p>{{ __('statements.period') }}: {{ $period }}</p>
    <table>
        <tr><th>{{ __('statements.description') }}</th><td></td><td class="num">{{ __('statements.opening') }}: {{ $money($opening) }}</td></tr>
    </table>
    @if(count($rows) === 0)
        <p>{{ __('statements.none') }}</p>
    @else
        <table>
            <tr>
                <th>{{ __('statements.date') }}</th><th>{{ __('statements.type') }}</th><th>{{ __('statements.reference') }}</th>
                <th>{{ __('statements.description') }}</th><th class="num">{{ __('statements.debit') }}</th><th class="num">{{ __('statements.credit') }}</th><th class="num">{{ __('statements.balance') }}</th>
            </tr>
            @foreach($rows as $r)
                <tr>
                    <td>{{ $r['at']->format('d M Y') }}</td>
                    <td>{{ __('statements.types.'.$r['type']) }}</td>
                    <td>{{ $r['ref'] }}</td>
                    <td>{{ \App\Services\Pdf::shape($r['description']) }}</td>
                    <td class="num">{{ $r['debit'] ? $money($r['debit']) : '' }}</td>
                    <td class="num">{{ $r['credit'] ? $money($r['credit']) : '' }}</td>
                    <td class="num">{{ $money($r['balance']) }}</td>
                </tr>
            @endforeach
        </table>
    @endif
    <table>
        <tr><th>{{ __('statements.closing') }}</th><td class="num"><strong>{{ $money($closing) }}</strong></td></tr>
    </table>
@endsection
