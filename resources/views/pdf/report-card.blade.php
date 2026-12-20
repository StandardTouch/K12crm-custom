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

<table class="block">
    <tr>
        <th>{{ __('sis_reports.subject') }}</th>
        <th class="num">{{ __('sis_reports.score') }}</th>
        <th>{{ __('sis_reports.band') }}</th>
        <th>{{ __('sis_reports.comment') }}</th>
        <th class="ar">{{ $shape(__('sis_reports.subject_ar')) }}</th>
    </tr>
    @forelse($d['results'] ?? [] as $row)
        <tr>
            <td>{{ $row['subject'] }}</td>
            <td class="num ltr">{{ $row['percent'] !== null ? rtrim(rtrim(number_format((float) $row['percent'], 1), '0'), '.') : '-' }}</td>
            <td>{{ $row['band'] ?? '' }}</td>
            <td>{{ $row['comment'] ?? '' }}</td>
            <td class="ar">{{ $shape($row['subjectAr'] ?? '') }}<br><span class="label">{{ $shape($row['commentAr'] ?? '') }}</span></td>
        </tr>
    @empty
        <tr><td colspan="5">{{ __('sis_reports.no_results') }}</td></tr>
    @endforelse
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
