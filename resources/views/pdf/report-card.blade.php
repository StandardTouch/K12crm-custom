@extends('pdf.layout')

@section('content')
@php
    $d = $data;
    $shape = fn ($t) => \App\Services\Pdf::shape($t);
    $att = $d['attendance'] ?? [];
@endphp
<style>
    .watermark { position: fixed; top: 35%; left: 10%; font-size: 90pt; color: rgba(142, 58, 157, 0.08); transform: rotate(-30deg); }
    .ar { direction: rtl; unicode-bidi: isolate; }
    .ltr { direction: ltr; unicode-bidi: isolate; }
    .block { margin: 10px 0; }
    .label { color: #6b7280; font-size: 9pt; }
</style>
@if (!empty($draft))
    <div class="watermark">DRAFT</div>
@endif
<h2>{{ __('sis_reports.card_title') }} <span class="ar">{{ $shape(__('sis_reports.card_title_ar')) }}</span></h2>
<p class="meta">{{ $d['period']['name'] ?? '' }} · {{ $shape($d['period']['name'] ?? '') }} · r{{ $card->revision ?? 1 }}</p>

<table class="block">
    <tr>
        <td><span class="label">{{ __('sis_reports.student') }}</span><br>{{ $d['student']['name'] ?? '' }}</td>
        <td class="ar"><span class="label">{{ $shape(__('sis_reports.student_ar')) }}</span><br>{{ $shape($d['student']['nameAr'] ?? '') }}</td>
    </tr>
    <tr>
        <td><span class="label">{{ __('sis_reports.student_no') }}</span><br><span class="ltr">{{ $d['student']['studentNo'] ?? '' }}</span> · {{ $d['student']['grade'] ?? '' }} {{ $d['student']['section'] ?? '' }}</td>
        <td class="ar"><span class="label">{{ $shape(__('sis_reports.attendance')) }}</span><br>
            <span class="ltr">{{ $att['present'] ?? 0 }} / {{ $att['total'] ?? 0 }}</span>
            @if(!empty($att['percent'])) (<span class="ltr">{{ $att['percent'] }}%</span>) @endif
        </td>
    </tr>
</table>

@php $layout = $d['layout'] ?? ['columns' => [], 'rows' => [], 'summary' => [], 'title' => '', 'titleAr' => '']; @endphp
<p class="label">{{ $layout['title'] }} · <span class="ar">{{ $shape($layout['titleAr'] ?? '') }}</span></p>
<table class="block">
    <tr>
        @foreach($layout['columns'] as $col)
            <th class="{{ $loop->last ? '' : '' }}">{{ $col['label'] }}<br><span class="ar label">{{ $shape($col['labelAr']) }}</span></th>
        @endforeach
    </tr>
    @forelse($layout['rows'] as $row)
        <tr>
            @foreach($layout['columns'] as $col)
                @php $v = $row[$col['key']] ?? null; @endphp
                @if($col['key'] === 'subject')
                    <td>{{ $v }}@if(!empty($row['subjectAr']))<br><span class="ar label">{{ $shape($row['subjectAr']) }}</span>@endif</td>
                @elseif(is_numeric($v))
                    <td class="num ltr">{{ rtrim(rtrim(number_format((float) $v, 2), '0'), '.') }}</td>
                @else
                    <td>{{ $v ?? '-' }}</td>
                @endif
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ max(1, count($layout['columns'])) }}">{{ __('sis_reports.no_results') }}</td></tr>
    @endforelse
</table>

<table class="block">
    @foreach($layout['summary'] as $line)
        <tr>
            <td><span class="label">{{ $line['label'] }}</span> {{ $line['value'] ?? '-' }}</td>
            <td class="ar"><span class="label">{{ $shape($line['labelAr']) }}</span> {{ $shape((string) ($line['valueAr'] ?? '')) }}</td>
        </tr>
    @endforeach
</table>

<table class="block">
    <tr>
        <td><span class="label">{{ __('sis_reports.homeroom_comment') }}</span><br>{{ $d['homeroom']['en'] ?? '' }}</td>
        <td class="ar"><span class="label">{{ $shape(__('sis_reports.homeroom_comment_ar')) }}</span><br>{{ $shape($d['homeroom']['ar'] ?? '') }}</td>
    </tr>
    @if(!empty($d['homeroom']['effort']))
        <tr><td colspan="2"><span class="label">{{ __('sis_reports.effort') }}</span> {{ $d['homeroom']['effort'] }}</td></tr>
    @endif
</table>

<table class="block">
    <tr>
        <td>{{ __('sis_reports.signature_teacher') }} ____________</td>
        <td>{{ __('sis_reports.signature_head') }} ____________</td>
        <td>{{ __('sis_reports.signature_parent') }} ____________</td>
    </tr>
</table>
<p class="meta">{{ __('sis_reports.ref') }}: <span class="ltr">RC-{{ $card->student_id ?? '' }}-{{ $card->grading_period_id ?? '' }}-r{{ $card->revision ?? 1 }}</span></p>
@endsection
