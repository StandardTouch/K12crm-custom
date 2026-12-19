@extends('pdf.layout')

@section('content')
    <h2>{{ $name }}</h2>
    <p>{{ $school->name }} · {{ $generated }} · {{ count($rows) }} rows</p>
    <table>
        <tr>@foreach($headers as $h)<th>{{ $h }}</th>@endforeach</tr>
        @foreach($rows as $row)
            <tr>@foreach($row as $cell)<td>{{ \App\Services\Pdf::shape((string) $cell) }}</td>@endforeach</tr>
        @endforeach
    </table>
@endsection
