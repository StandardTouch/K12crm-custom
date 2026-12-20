<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('sis_engagement.verify_title') }}</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f9fafb; margin: 0; padding: 24px; color: #111827; }
        .box { max-width: 420px; margin: 40px auto; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 24px; }
        .state { font-size: 20px; font-weight: 700; }
        .valid { color: #15803d; }
        .revoked, .unknown { color: #b91c1c; }
        .muted { color: #6b7280; font-size: 14px; }
    </style>
</head>
<body>
    <div class="box">
        @if ($result['state'] === 'valid')
            <div class="state valid">{{ __('sis_engagement.verify_valid') }}</div>
        @elseif ($result['state'] === 'revoked')
            <div class="state revoked">{{ __('sis_engagement.verify_revoked') }}</div>
        @else
            <div class="state unknown">{{ __('sis_engagement.verify_unknown') }}</div>
        @endif
        @if ($result['name'])
            <p><strong>{{ $result['name'] }}</strong></p>
            <p class="muted">{{ $result['school'] }} · {{ __('sis_engagement.card_version') }} {{ $result['version'] }}</p>
        @endif
    </div>
</body>
</html>
