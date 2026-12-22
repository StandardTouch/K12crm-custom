<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Admission offer {{ $ref }}</title>
<style>
  body { font-family: "Noto Naskh Arabic", "DejaVu Sans", Arial, sans-serif; color: #1f1f1f; margin: 40px; line-height: 1.7; }
  h1 { font-size: 20px; margin: 0 0 4px; }
  .muted { color: #666; font-size: 12px; }
  .block { margin: 24px 0; }
  .ar { direction: rtl; text-align: right; border-top: 1px solid #ddd; padding-top: 16px; }
  @media print { .noprint { display: none; } body { margin: 16px; } }
</style>
</head>
<body>
<div class="noprint" style="margin-bottom:16px"><button onclick="window.print()">Print or save as PDF</button></div>
<h1>{{ $school }}</h1>
<div class="muted">Admission offer · Reference {{ $ref }} · {{ $student }} · {{ $grade }} · {{ $campus }}</div>
@if($expires)<div class="muted">Valid until {{ $expires }}</div>@endif

<div class="block">{!! nl2br(e($bodyEn)) !!}</div>
@if(!empty($conditionsEn))
<div class="block"><strong>Conditions of this offer</strong><ul>@foreach($conditionsEn as $c)<li>{{ $c }}</li>@endforeach</ul></div>
@endif

<div class="block ar">{!! nl2br(e($bodyAr)) !!}</div>
@if(!empty($conditionsAr))
<div class="block ar"><strong>شروط هذا العرض</strong><ul>@foreach($conditionsAr as $c)<li>{{ $c }}</li>@endforeach</ul></div>
@endif
@if(!empty($fees['lines']))
<div class="block">
<strong>Fees / الرسوم</strong>
<table style="border-collapse:collapse;width:100%;max-width:480px">
@foreach($fees['lines'] as $line)
<tr><td>{{ $line['description'] }}</td><td style="text-align:right">{{ $line['amount'] }}</td></tr>
@endforeach
<tr><td>VAT / ضريبة القيمة المضافة</td><td style="text-align:right">{{ $fees['vat'] }}</td></tr>
<tr><td><strong>Total / الإجمالي</strong></td><td style="text-align:right"><strong>{{ $fees['total'] }}</strong></td></tr>
@if($fees['deposit'])
<tr><td>Deposit / العربون</td><td style="text-align:right">{{ $fees['deposit'] }}</td></tr>
@endif
</table>
</div>
@endif
</body>
</html>
