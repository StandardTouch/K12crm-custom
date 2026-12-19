<!doctype html>
<html lang="{{ $lang }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <style>
        @font-face { font-family: 'NotoNaskh'; font-style: normal; font-weight: normal; src: url("{{ $fontPath }}") format("truetype"); }
        body { font-family: 'NotoNaskh', DejaVu Sans, sans-serif; font-size: 11pt; color: #1f2937; }
        .header { border-bottom: 2px solid #8E3A9D; padding-bottom: 8px; margin-bottom: 16px; }
        .school { font-size: 16pt; font-weight: bold; }
        .meta { color: #6b7280; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 6px 4px; text-align: {{ $dir === 'rtl' ? 'right' : 'left' }}; }
        th { background: #f9fafb; font-weight: bold; }
        .num { text-align: {{ $dir === 'rtl' ? 'left' : 'right' }}; }
        .footer { position: fixed; bottom: -10px; left: 0; right: 0; text-align: center; color: #9ca3af; font-size: 8pt; }
    </style>
</head>
<body>
    <div class="header">
        <div class="school">{{ \App\Services\Pdf::shape($school?->name) }}</div>
        <div class="meta">{{ $school?->city }}</div>
    </div>
    @yield('content')
    <div class="footer">Powered by StandardTouch</div>
</body>
</html>
