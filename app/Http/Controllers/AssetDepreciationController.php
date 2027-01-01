<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\AssetDepreciationReportService;
use App\Services\AssetDepreciationService;
use App\Services\RoleAccessService;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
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
        AssetDepreciationReportService $report
    ): View {
        $this->ensureFinancial($request);

        return view('assets.depreciation-index', $report->build($request, true));
    }

    public function export(
        Request $request,
        AssetDepreciationReportService $report
    ): BinaryFileResponse {
        $this->ensureFinancial($request);

        $data = $report->build($request, false);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('استهلاک اموال');
        $sheet->setRightToLeft(true);

        $headers = [
            'ردیف',
            'کد اموال',
            'کد انبار',
            'عنوان',
            'دسته‌بندی',
            'تحویل‌گیرنده (پرسنل)',
            'واحد سازمانی / بخش',
            'سایت / ساختمان',
            'موقعیت مکانی',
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
                (string) ($asset->category?->name ?? ''),
                (string) ($asset->custodyEmployee?->display_name ?? ''),
                (string) ($asset->custodyDepartment?->name ?? ''),
                (string) ($asset->currentSite?->name ?? ''),
                (string) ($asset->currentLocation?->name ?? ''),
                JalaliDate::date($asset->getRawOriginal('purchase_date'), ''),
                $depreciation['purchase_price'],
                $depreciation['useful_life_years'] ?? '',
                $depreciation['start_date'] !== null
                    ? JalaliDate::date($depreciation['start_date'], '')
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
