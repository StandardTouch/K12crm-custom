@extends('pdf.layout')

@section('content')
@php $d = $data; $shape = fn ($t) => \App\Services\Pdf::shape($t); @endphp
<h2>{{ __('sis_reports.transcript_title') }} <span class="ar">{{ $shape(__('sis_reports.transcript_title_ar')) }}</span></h2>
<table>
    <tr>
        <td><span class="label">{{ __('sis_reports.student') }}</span><br>{{ $d['student']['name'] }}</td>
        <td class="ar">{{ $shape($d['student']['nameAr'] ?? '') }}</td>
        <td><span class="label">{{ __('sis_reports.student_no') }}</span><br><span class="ltr">{{ $d['student']['studentNo'] ?? '' }}</span></td>
    </tr>
</table>
@forelse($d['periods'] as $p)
    <h3>{{ $p['year'] ?? '' }} · {{ $p['period'] ?? '' }}</h3>
    <table>
        <tr><th>{{ __('sis_reports.subject') }}</th><th class="num">{{ __('sis_reports.score') }}</th><th>{{ __('sis_reports.band') }}</th><th class="ar">{{ $shape(__('sis_reports.subject_ar')) }}</th></tr>
        @foreach($p['results'] as $row)
            <tr>
                <td>{{ $row['subject'] }}</td>
                <td class="num ltr">{{ $row['percent'] !== null ? $row['percent'] : '-' }}</td>
                <td>{{ $row['band'] ?? '' }}</td>
                <td class="ar">{{ $shape($row['subjectAr'] ?? '') }}</td>
            </tr>
        @endforeach
    </table>
@empty
    <p>{{ __('sis_reports.no_results') }}</p>
@endforelse
@endsection
