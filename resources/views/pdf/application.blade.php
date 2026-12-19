@extends('pdf.layout')

@section('content')
    <h2>{{ \App\Services\Pdf::shape($application->student->fullName()) }}</h2>
    <table class="meta-table">
        <tr><th>Reference</th><td>{{ $application->ref_no }}</td><th>Stage</th><td>{{ \App\Services\Pdf::shape($application->stage) }}</td></tr>
        <tr><th>Grade</th><td>{{ \App\Services\Pdf::shape($application->grade?->name) }}</td><th>Campus</th><td>{{ \App\Services\Pdf::shape($application->campus?->name) }}</td></tr>
        <tr><th>Date of birth</th><td>{{ $application->student->date_of_birth?->format('d M Y') ?? '—' }}</td><th>Family</th><td>{{ \App\Services\Pdf::shape($application->family?->name) }}</td></tr>
    </table>

    @if($listed)
        <h3>Documents</h3>
        <table>
            @foreach($listed as $item)
                <tr><td>{{ \App\Services\Pdf::shape($item['name']) }}</td><td class="meta">{{ \App\Services\Pdf::shape($item['note']) }}</td></tr>
            @endforeach
        </table>
    @endif

    @foreach($steps as $step)
        <h3>{{ \App\Services\Pdf::shape($step['title']) }}</h3>
        <table>
            @foreach($step['rows'] as $row)
                <tr><th style="width: 40%">{{ \App\Services\Pdf::shape($row['label']) }}</th><td>{{ \App\Services\Pdf::shape($row['value']) }}</td></tr>
            @endforeach
        </table>
    @endforeach

    @foreach($documents as $doc)
        <div style="page-break-before: always;">
            <h3>{{ \App\Services\Pdf::shape($doc['name']) }}</h3>
            <div class="meta">{{ $doc['file'] }}</div>
            <img src="{{ $doc['src'] }}" style="max-width: 100%; max-height: 240mm;" />
        </div>
    @endforeach

    <div class="meta" style="margin-top: 12px;">Exported {{ $generated }}</div>
@endsection
