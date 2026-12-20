@extends('pdf.layout')

@section('content')
@php $d = $data; $shape = fn ($t) => \App\Services\Pdf::shape($t); $e = $d['enrollment']; @endphp
<h2>{{ __('sis_reports.letter_'.$d['type']) }} <span class="ar">{{ $shape(__('sis_reports.letter_'.$d['type'].'_ar')) }}</span></h2>
<p>{{ __('sis_reports.letter_body', ['name' => $d['student']['name'], 'grade' => $e['grade'] ?? '', 'from' => $e['startsOn'] ?? '', 'to' => $e['endsOn'] ?? '']) }}</p>
<p class="ar">{{ $shape(__('sis_reports.letter_body_ar', ['name' => $d['student']['nameAr'] ?? $d['student']['name'], 'grade' => $e['grade'] ?? '', 'from' => $e['startsOn'] ?? '', 'to' => $e['endsOn'] ?? ''])) }}</p>
<p class="meta">{{ __('sis_reports.student_no') }}: <span class="ltr">{{ $d['student']['studentNo'] ?? '' }}</span></p>
@endsection
