<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\AssetDepreciationService;
use App\Services\RoleAccessService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AssetDepreciationController extends Controller
{
    public const STATUS_FILTERS = [
        'all',
        'active',
        'fully_depreciated',
        'without',
    ];

    public function index(
        Request $request,
        AssetDepreciationService $service
    ): View {
        $this->ensureFinancial($request);

        $data = $this->data($request, $service, true);

        return view('assets.depreciation-index', $data);
    }

    public function export(
        Request $request,
        AssetDepreciationService $service
    ): BinaryFileResponse {
        $this->ensureFinancial($request);

        $data = $this->data($request, $service, false);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('استهلاک اموال');

        $headers = [
            'ردیف',
            'کد اموال',
            'کد انبار',
            'عنوان',
            'تاریخ تحصیل',
            'بهای تحصیل (ریال)',
            'عمر مفید (سال)',
            'تاریخ شروع استهلاک',
            'استهلاک سالانه (ریال)',
            'استهلاک انباشته (ریال)',
            'ارزش دفتری (ریال)',
            'درصد استهلاک',
            'وضعیت',
        ];

        foreach ($headers as $index => $header) {
            $cell = $sheet->getCell([$index + 1, 1]);
            $cell->setValue($header);
            $cell->setDataType(DataType::TYPE_STRING);
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth(24);
        }

        $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true);
        $sheet->getStyle('A1:'.$lastColumn.'1')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE5EDF7');
        $sheet->getStyle('A1:'.$lastColumn.'1')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->freezePane('A2');

        $rowNumber = 2;
        foreach ($data['allRows'] as $index => $row) {
            $asset = $row['asset'];
            $depreciation = $row['depreciation'];

            $values = [
                $index + 1,
                (string) ($asset->getRawOriginal('asset_code') ?? ''),
                (string) ($asset->getRawOriginal('inventory_code') ?? ''),
                (string) $asset->title,
                \App\Support\JalaliDate::date($asset->getRawOriginal('purchase_date'), ''),
                $depreciation['purchase_price'],
                $depreciation['useful_life_years'] ?? '',
                $depreciation['start_date'] !== null
                    ? \App\Support\JalaliDate::date($depreciation['start_date'], '')
                    : '',
                $depreciation['annual_depreciation'],
                $depreciation['accumulated_depreciation'],
                $depreciation['book_value'],
                $depreciation['depreciation_percentage'].'%',
                $depreciation['status_label'],
            ];

            foreach ($values as $columnIndex => $value) {
                $sheet->setCellValue([$columnIndex + 1, $rowNumber], $value);
            }

            $rowNumber++;
        }

        $directory = storage_path('app/tmp/depreciation');
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $path = $directory.DIRECTORY_SEPARATOR
            .'depreciation-'.now()->format('Ymd-His-u').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return response()->download($path, 'depreciation-report.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(
        Request $request,
        AssetDepreciationService $service,
        bool $paginate
    ): array {
        $user = $request->user();

        $status = (string) $request->query('status', 'all');
        if (! in_array($status, self::STATUS_FILTERS, true)) {
            $status = 'all';
        }

        $search = trim((string) $request->query('q', ''));

        $query = Asset::withoutGlobalScopes()->select([
            'id',
            'company_id',
            'asset_code',
            'inventory_code',
            'title',
            'serial_number',
            'purchase_date',
            'purchase_price',
            'salvage_value',
            'useful_life_years',
            'depreciation_start_date',
            'status',
            'custody_type',
        ]);

        if (! $user->isSuperAdmin()) {
            $query->where('company_id', $user->company_id);
        }

        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search): void {
                $term = '%'.$search.'%';
                $searchQuery
                    ->whereLike('asset_code', $term)
                    ->orWhereLike('inventory_code', $term)
                    ->orWhereLike('title', $term)
                    ->orWhereLike('serial_number', $term);
            });
        }

        $assets = $query->orderByDesc('id')->get();
        $deliveryDates = $service->firstDeliveryDates(
            $assets->pluck('id')->map(fn ($id): int => (int) $id)->all()
        );

        $allRows = $assets->map(function (Asset $asset) use ($service, $deliveryDates): array {
            $delivery = $deliveryDates[(int) $asset->id] ?? null;

            return [
                'asset' => $asset,
                'depreciation' => $service->calculate($asset, $delivery),
            ];
        })->values();

        $summary = [
            'all' => $allRows->count(),
            'active' => $allRows
                ->filter(fn (array $row): bool => $row['depreciation']['status'] === AssetDepreciationService::STATUS_ACTIVE)
                ->count(),
            'fully_depreciated' => $allRows
                ->filter(fn (array $row): bool => $row['depreciation']['status'] === AssetDepreciationService::STATUS_FULLY_DEPRECIATED)
                ->count(),
            'without' => $allRows
                ->filter(fn (array $row): bool => in_array($row['depreciation']['status'], [
                    AssetDepreciationService::STATUS_NOT_CONFIGURED,
                    AssetDepreciationService::STATUS_NOT_STARTED,
                ], true))
                ->count(),
            'purchase_value' => $allRows->sum(fn (array $row): float => $row['depreciation']['purchase_price']),
            'accumulated_depreciation' => $allRows->sum(fn (array $row): float => $row['depreciation']['accumulated_depreciation']),
            'book_value' => $allRows->sum(fn (array $row): float => $row['depreciation']['book_value']),
        ];

        $filtered = $allRows->filter(function (array $row) use ($status): bool {
            $rowStatus = $row['depreciation']['status'];

            return match ($status) {
                'active' => $rowStatus === AssetDepreciationService::STATUS_ACTIVE,
                'fully_depreciated' => $rowStatus === AssetDepreciationService::STATUS_FULLY_DEPRECIATED,
                'without' => in_array($rowStatus, [
                    AssetDepreciationService::STATUS_NOT_CONFIGURED,
                    AssetDepreciationService::STATUS_NOT_STARTED,
                ], true),
                default => true,
            };
        })->values();

        $rows = $filtered;

        if ($paginate) {
            $page = max(1, (int) $request->query('page', 1));
            $perPage = 25;

            $rows = new LengthAwarePaginator(
                $filtered->forPage($page, $perPage)->values(),
                $filtered->count(),
                $perPage,
                $page,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );
        }

        return [
            'rows' => $rows,
            'allRows' => $filtered,
            'summary' => $summary,
            'status' => $status,
            'search' => $search,
        ];
    }

    private function ensureFinancial(Request $request): void
    {
        $user = $request->user();

        if (! app(RoleAccessService::class)->financial($user)) {
            abort(403);
        }

        if (! $user->isSuperAdmin() && $user->company_id === null) {
            abort(403);
        }
    }
}
