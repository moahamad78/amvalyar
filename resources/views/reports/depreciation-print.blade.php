<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>گزارش استهلاک اموال</title>
    <style>
        @font-face { font-family: Vazirmatn; src: url('{{ asset('fonts/Vazirmatn-variable.woff2') }}') format('woff2'); }
        * { box-sizing: border-box; }
        body { margin: 24px; color: #111827; font-family: Vazirmatn, Tahoma, sans-serif; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; }
        h1 { margin: 0 0 5px; font-size: 22px; }
        .muted { color: #64748b; font-size: 12px; }
        button, a { border: 1px solid #cbd5e1; background: #fff; border-radius: 7px; padding: 8px 14px; text-decoration: none; color: #0f172a; cursor: pointer; }
        .summary { display: flex; flex-wrap: wrap; gap: 12px; margin: 14px 0; }
        .summary div { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 11px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px; text-align: right; }
        th { background: #f1f5f9; }
        @media print { .toolbar button, .toolbar a { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
<div class="toolbar">
    <div>
        <h1>گزارش استهلاک اموال</h1>
        <div class="muted">
            {{ number_format($summary['all']) }} رکورد — تولید شده در {{ \App\Support\JalaliDate::dateTime($generatedAt) }}
            @if($asOf ?? null) — محاسبه تا {{ \App\Support\JalaliDate::date($asOf) }} @endif
        </div>
    </div>
    <div>
        <button onclick="window.print()">چاپ / ذخیره PDF</button>
        <a href="{{ route('reports.depreciation', request()->query()) }}">بازگشت</a>
    </div>
</div>

<div class="summary">
    <div>بهای تحصیل: <strong>{{ number_format($summary['purchase_value']) }}</strong> ریال</div>
    <div>استهلاک انباشته: <strong>{{ number_format($summary['accumulated_depreciation']) }}</strong> ریال</div>
    <div>ارزش دفتری: <strong>{{ number_format($summary['book_value']) }}</strong> ریال</div>
    <div>در حال استهلاک: <strong>{{ number_format($summary['active']) }}</strong></div>
    <div>کاملاً مستهلک: <strong>{{ number_format($summary['fully_depreciated']) }}</strong></div>
</div>

<h2 style="font-size:15px;margin-top:18px;">جمع‌بندی بر اساس {{ $groupsCatalog[$group] ?? '' }}</h2>
<table>
    <thead>
    <tr>
        <th>گروه</th>
        <th>تعداد</th>
        <th>بهای تحصیل</th>
        <th>استهلاک انباشته</th>
        <th>ارزش دفتری</th>
        <th>سهم</th>
    </tr>
    </thead>
    <tbody>
    @forelse($groups as $bucket)
        <tr>
            <td>{{ $bucket['label'] }}</td>
            <td>{{ number_format($bucket['count']) }}</td>
            <td>{{ number_format($bucket['purchase_value']) }}</td>
            <td>{{ number_format($bucket['accumulated_depreciation']) }}</td>
            <td>{{ number_format($bucket['book_value']) }}</td>
            <td>{{ number_format($bucket['share'], 1) }}٪</td>
        </tr>
    @empty
        <tr><td colspan="6">داده‌ای پیدا نشد.</td></tr>
    @endforelse
    </tbody>
</table>

<h2 style="font-size:15px;margin-top:18px;">جزئیات دارایی‌ها</h2>
<table>
    <thead>
    <tr>
        <th>کد اموال</th>
        <th>عنوان</th>
        <th>پرسنل</th>
        <th>واحد / بخش</th>
        <th>سایت / ساختمان</th>
        <th>موقعیت</th>
        <th>بهای تحصیل</th>
        <th>عمر مفید</th>
        <th>شروع استهلاک</th>
        <th>استهلاک سالانه</th>
        <th>استهلاک انباشته</th>
        <th>ارزش دفتری</th>
        <th>وضعیت</th>
    </tr>
    </thead>
    <tbody>
    @forelse($allRows as $row)
        @php($asset = $row['asset'])
        @php($dep = $row['depreciation'])
        <tr>
            <td>{{ $asset->asset_code ?: ($asset->inventory_code ?: '-') }}</td>
            <td>{{ $asset->title }}</td>
            <td>{{ $asset->custodyEmployee?->display_name ?? '-' }}</td>
            <td>{{ $asset->custodyDepartment?->name ?? '-' }}</td>
            <td>{{ $asset->currentSite?->name ?? '-' }}</td>
            <td>{{ $asset->currentLocation?->name ?? '-' }}</td>
            <td>{{ number_format($dep['purchase_price']) }}</td>
            <td>{{ $dep['useful_life_years'] ?? '-' }}</td>
            <td>{{ $dep['start_date'] ? \App\Support\JalaliDate::date($dep['start_date']) : '-' }}</td>
            <td>{{ number_format($dep['annual_depreciation']) }}</td>
            <td>{{ number_format($dep['accumulated_depreciation']) }}</td>
            <td>{{ number_format($dep['book_value']) }}</td>
            <td>{{ $dep['status_label'] }}</td>
        </tr>
    @empty
        <tr><td colspan="13">رکوردی مطابق فیلتر پیدا نشد.</td></tr>
    @endforelse
    </tbody>
</table>
</body>
</html>
