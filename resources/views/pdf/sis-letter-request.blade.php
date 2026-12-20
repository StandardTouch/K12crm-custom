<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #222; }
h1 { font-size: 18px; margin-bottom: 4px; }
.meta { color: #666; font-size: 11px; margin-bottom: 24px; }
td { padding: 4px 8px; vertical-align: top; }
.label { color: #666; width: 30%; }
.foot { margin-top: 40px; font-size: 10px; color: #666; }
</style>
</head>
<body>
    <h1>{{ $school }}</h1>
    <div class="meta">{{ $title }} · {{ $date }} · {{ $reference }}</div>
    <p>This letter confirms the details below for the student named. It is issued by the school registrar.</p>
    <table>
        <tr><td class="label">Student</td><td>{{ $student }}</td></tr>
        <tr><td class="label">Student number</td><td>{{ $studentNo }}</td></tr>
        <tr><td class="label">Date of birth</td><td>{{ $dob }}</td></tr>
        <tr><td class="label">Grade</td><td>{{ $grade ?? '-' }}</td></tr>
        <tr><td class="label">Campus</td><td>{{ $campus ?? '-' }}</td></tr>
    </table>
    <p class="foot">Check this letter against the school record using the reference above.</p>
</body>
</html>
