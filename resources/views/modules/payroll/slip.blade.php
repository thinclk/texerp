@php $money = fn ($v) => number_format((float) $v, 2); $who = $slip->snapshot['employee']; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Salary slip {{ $who['code'] }} {{ $slip->period_end->format('M Y') }}</title>
    <style>
        body { font: 13px/1.45 system-ui, sans-serif; color: #111; background: #fff; max-width: 720px; margin: 24px auto; padding: 0 16px; }
        h1 { font-size: 18px; margin: 0; } h2 { font-size: 13px; margin: 18px 0 4px; }
        table { width: 100%; border-collapse: collapse; } td { padding: 3px 0; border-bottom: 1px solid #ddd; } td:last-child { text-align: right; font-variant-numeric: tabular-nums; }
        .muted { color: #666; } .total td { font-weight: 600; border-bottom: 2px solid #111; } .banner { border: 2px solid #b91c1c; color: #b91c1c; padding: 6px 10px; margin: 12px 0; font-weight: 600; }
        @media print { button { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <button type="button" onclick="window.print()" style="float:right">Print</button>
    <h1>{{ $company?->name ?? config('tex.company.name') }}</h1>
    <p class="muted">Salary slip for {{ $slip->period_start->format('j M Y') }} – {{ $slip->period_end->format('j M Y') }}</p>
    @if ($slip->status !== 'finalised')<p class="banner">{{ $slip->status === 'reversed' ? 'REVERSED — not valid' : 'DRAFT — not approved' }}</p>@endif
    <p><strong>{{ $who['name'] }}</strong> ({{ $who['code'] }})<br>{{ collect([$who['designation'], $who['department'], $who['division']])->filter()->implode(' · ') }}</p>
    @foreach (['earning' => 'Earnings', 'deduction' => 'Deductions', 'employer' => 'Employer contributions (not deducted from pay)'] as $category => $title)
        @if ($slip->lines->where('category', $category)->isNotEmpty())
            <h2>{{ $title }}</h2>
            <table>@foreach ($slip->lines->where('category', $category) as $l)<tr><td>{{ $l->name }} <span class="muted">— {{ $l->calculation }}</span></td><td>{{ $money($l->amount) }}</td></tr>@endforeach</table>
        @endif
    @endforeach
    <h2>Summary ({{ $slip->currency_code }})</h2>
    <table>
        <tr><td>Gross pay</td><td>{{ $money($slip->gross) }}</td></tr>
        <tr><td>Total deductions</td><td>{{ $money($slip->deductions) }}</td></tr>
        <tr class="total"><td>Net pay</td><td>{{ $money($slip->net) }}</td></tr>
    </table>
    @if ($slip->paid_at)<p class="muted">Paid {{ $slip->paid_at->format('j M Y') }}, reference {{ $slip->payment_reference }}</p>@endif
</body>
</html>
