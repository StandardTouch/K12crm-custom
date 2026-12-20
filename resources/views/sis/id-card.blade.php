<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('sis_engagement.card_title') }} - {{ $name }}</title>
    <style>
        @page { size: 86mm 54mm; margin: 0; }
        body { font-family: system-ui, sans-serif; margin: 0; background: #f3f4f6; }
        .card { width: 86mm; height: 54mm; box-sizing: border-box; padding: 4mm; background: #fff; border: 1px solid #d1d5db; border-radius: 3mm; display: flex; gap: 4mm; margin: 8mm auto; }
        .photo { width: 22mm; height: 28mm; object-fit: cover; border-radius: 2mm; background: #e5e7eb; }
        .meta { flex: 1; font-size: 9pt; }
        .name { font-size: 12pt; font-weight: 700; }
        .muted { color: #6b7280; font-size: 8pt; }
        .qr { width: 22mm; height: 22mm; }
        .revoked { color: #b91c1c; font-weight: 700; }
        .toolbar { text-align: center; margin: 4mm; }
        @media print { .toolbar { display: none; } body { background: #fff; } .card { margin: 0; border: 0; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('sis_engagement.card_print') }}</button></div>
    <div class="card">
        @if ($photoUrl)
            <img class="photo" src="{{ $photoUrl }}" alt="">
        @else
            <div class="photo"></div>
        @endif
        <div class="meta">
            <div class="muted">{{ $school }}</div>
            <div class="name">{{ $name }}</div>
            <div>{{ $role }}</div>
            <div class="muted">{{ __('sis_engagement.card_version') }} {{ $version }}
                @if ($status === 'revoked')
                    · <span class="revoked">{{ __('sis_engagement.card_revoked') }}</span>
                @endif
            </div>
        </div>
        <div>
            @if ($qr)
                <div class="qr">{!! $qr !!}</div>
            @else
                <div class="muted" style="word-break: break-all; width: 22mm;">{{ $verifyUrl }}</div>
            @endif
        </div>
    </div>
</body>
</html>
