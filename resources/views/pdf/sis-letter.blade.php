@extends('pdf.layout')

@section('content')
    <h2>{{ $title }}</h2>
    <p>{{ $school?->name }} · <span dir="ltr">{{ $issuedOn }}</span></p>
    <p><strong>{{ $student?->fullName() }}</strong>@if($student?->student_no) · <span dir="ltr">{{ $student->student_no }}</span>@endif</p>
    <div style="white-space: pre-line;">{{ $bodyEn }}</div>
    @if($bodyAr)
        <hr />
        <div dir="rtl" style="text-align: right; white-space: pre-line;">{{ $bodyAr }}</div>
    @endif
@endsection
