@php
    $isOrganization =
        ($inventoryRequest->delivery_target_type ?? 'employee')
        ===
        'organization';

    $organizationTarget =
        collect([
            $inventoryRequest->targetSite?->name,
            $inventoryRequest->targetDepartment?->name,
            $inventoryRequest->targetLocation?->name,
        ])->filter()->implode(' / ');

    $recipient =
        $isOrganization
            ? ($organizationTarget !== '' ? $organizationTarget : '-')
            : (
                $inventoryRequest->requesterEmployee?->display_name
                ?? $inventoryRequest->requesterUser?->name
                ?? '-'
            );

    $actorName =
        $step->actedByUser?->name
        ?? $step->actedByEmployee?->display_name
        ?? '-';
@endphp

<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>رسید تحویل کالا — {{ $inventoryRequest->request_number }}</title>

    <style>
        * { box-sizing: border-box; }

        html, body {
            margin: 0;
            padding: 0;
            background: #f3f4f6;
            color: #111827;
            font-family: Tahoma, Arial, sans-serif;
        }

        .toolbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            display: flex;
            gap: 8px;
            align-items: center;
            justify-content: center;
            padding: 10px;
            background: #fff;
            border-bottom: 1px solid #d1d5db;
        }

        .toolbar button,
        .toolbar a {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #111827;
            padding: 8px 14px;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            font-size: 13px;
        }

        .toolbar .primary {
            background: #111827;
            color: #fff;
            border-color: #111827;
        }

        .sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 10mm auto;
            padding: 15mm;
            background: #fff;
            border: 1px solid #e5e7eb;
        }

        .sheet-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10mm;
            padding-bottom: 4mm;
            border-bottom: 2px solid #111827;
        }

        h1 {
            margin: 0 0 2mm;
            font-size: 20pt;
        }

        .company {
            color: #4b5563;
            font-size: 11pt;
        }

        .doc-meta {
            font-size: 10pt;
            line-height: 1.9;
            text-align: left;
        }

        .meta {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 3mm 10mm;
            margin: 8mm 0;
            font-size: 10pt;
        }

        .meta span {
            display: block;
            color: #6b7280;
            font-size: 9pt;
            margin-bottom: 1mm;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5pt;
        }

        th, td {
            border: 1px solid #d1d5db;
            padding: 2mm;
            vertical-align: middle;
        }

        thead th {
            background: #f9fafb;
            font-weight: bold;
        }

        .signatures {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10mm;
            margin-top: 18mm;
        }

        .sign {
            padding-top: 12mm;
            border-top: 1px solid #9ca3af;
            text-align: center;
            font-size: 10pt;
            color: #374151;
        }

        .note {
            margin-top: 10mm;
            color: #6b7280;
            font-size: 9pt;
        }

        @page { size: A4; margin: 10mm; }

        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet {
                width: auto;
                min-height: 0;
                margin: 0;
                padding: 0;
                border: 0;
            }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <button
        type="button"
        class="primary"
        onclick="window.print()"
    >
        چاپ رسید
    </button>

    <a href="{{ route('final-warehouse-deliveries.history') }}">
        بازگشت به تاریخچه
    </a>
</div>

<div class="sheet">

    <div class="sheet-head">
        <div>
            <h1>
                رسید تحویل کالا
            </h1>

            <div class="company">
                {{ $inventoryRequest->company?->name ?? 'اموال‌یار' }}
            </div>
        </div>

        <div class="doc-meta">
            <div>
                شماره درخواست:
                <strong dir="ltr">{{ $inventoryRequest->request_number }}</strong>
            </div>

            <div>
                تاریخ تحویل:
                {{ $deliveredAt }}
            </div>

            <div>
                انبار:
                {{ $inventoryRequest->site?->name ?? '-' }}
            </div>
        </div>
    </div>

    <div class="meta">
        <div>
            <span>تحویل‌گیرنده</span>
            {{ $recipient }}
        </div>

        <div>
            <span>نوع تحویل</span>
            {{ $isOrganization ? 'استقرار به‌عنوان مال سازمانی' : 'تحویل به شخص درخواست‌کننده' }}
        </div>

        <div>
            <span>ثبت‌کنندهٔ تحویل</span>
            {{ $actorName }}
        </div>

        <div>
            <span>تعداد اموال</span>
            {{ $rows->count() }} قلم
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>قلم درخواست</th>
                <th>عنوان دارایی</th>
                <th>کد اموال / پلاک</th>
                <th>شماره سریال</th>
                <th>دسته / نوع</th>
            </tr>
        </thead>

        <tbody>
        @forelse($rows as $row)
            @php
                $asset = $row['asset'];
                $requestItem = $row['request_item'];
            @endphp

            <tr>
                <td>
                    {{ $loop->iteration }}
                </td>

                <td>
                    {{ $requestItem?->item_name ?? '-' }}
                </td>

                <td>
                    {{ $asset?->title ?? '-' }}
                </td>

                <td dir="ltr">
                    {{ $asset?->asset_code ?? '-' }}
                </td>

                <td dir="ltr">
                    {{ $asset?->serial_number ?? '-' }}
                </td>

                <td>
                    {{ $asset?->category?->name ?? '-' }}
                    /
                    {{ $asset?->assetType?->name ?? '-' }}
                </td>
            </tr>
        @empty
            <tr>
                <td
                    colspan="6"
                    style="text-align: center; color: #6b7280; padding: 8mm;"
                >
                    دارایی تحویل‌شده‌ای برای این درخواست ثبت نشده است.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>

    <div class="signatures">
        <div class="sign">
            مهر و امضای انبار
        </div>

        <div class="sign">
            امضای تحویل‌گیرنده
        </div>
    </div>

    <div class="note">
        این رسید پس از ثبت تحویل نهایی صادر شده است و سابقهٔ آن قابل ویرایش نیست.
    </div>

</div>

</body>
</html>
