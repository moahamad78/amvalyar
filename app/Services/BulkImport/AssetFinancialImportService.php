<?php

declare(strict_types=1);

namespace App\Services\BulkImport;

use App\Models\Asset;
use App\Models\User;
use App\Services\AuditLogService;
use App\Support\JalaliDate;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use RuntimeException;
use Throwable;

/**
 * Bulk completion of the financial source record of assets.
 *
 * Rows are matched to assets by asset code or warehouse (inventory) code.
 * Empty cells keep the current value. All rows are validated first; if one
 * row has an error, no row is written.
 */
final class AssetFinancialImportService
{
    public const MAX_ROWS = 1000;

    private const HEADERS = [
        'asset_code' => 'کد اموال',
        'inventory_code' => 'کد انبار',
        'purchase_date' => 'تاریخ خرید/تحصیل',
        'purchase_price' => 'بهای تحصیل (ریال)',
        'supplier_name' => 'تأمین‌کننده',
        'acquisition_document_number' => 'شماره سند تحصیل',
        'useful_life_years' => 'عمر مفید (سال)',
        'salvage_value' => 'ارزش اسقاط (ریال)',
        'depreciation_start_date' => 'تاریخ شروع استهلاک',
    ];

    private const HEADER_ALIASES = [
        'کد اموال' => 'asset_code',
        'کد دارایی' => 'asset_code',
        'کد انبار' => 'inventory_code',
        'تاریخ خرید/تحصیل' => 'purchase_date',
        'تاریخ تحصیل' => 'purchase_date',
        'تاریخ خرید' => 'purchase_date',
        'بهای تحصیل (ریال)' => 'purchase_price',
        'بهای تحصیل' => 'purchase_price',
        'مبلغ خرید' => 'purchase_price',
        'قیمت خرید' => 'purchase_price',
        'تأمین‌کننده' => 'supplier_name',
        'تامین کننده' => 'supplier_name',
        'تأمین کننده' => 'supplier_name',
        'تامین‌کننده' => 'supplier_name',
        'شماره سند تحصیل' => 'acquisition_document_number',
        'شماره سند' => 'acquisition_document_number',
        'شماره فاکتور' => 'acquisition_document_number',
        'عمر مفید (سال)' => 'useful_life_years',
        'عمر مفید' => 'useful_life_years',
        'سال عمر مفید' => 'useful_life_years',
        'ارزش اسقاط (ریال)' => 'salvage_value',
        'ارزش اسقاط' => 'salvage_value',
        'ارزش باقیمانده' => 'salvage_value',
        'تاریخ شروع استهلاک' => 'depreciation_start_date',
        'شروع استهلاک' => 'depreciation_start_date',
    ];

    public function template(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('اطلاعات مالی');

        $column = 1;
        foreach (self::HEADERS as $header) {
            $cell = $sheet->getCell([$column, 1]);
            $cell->setValue($header);
            $cell->setDataType(DataType::TYPE_STRING);
            $sheet->getColumnDimensionByColumn($column)->setWidth(24);
            $column++;
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count(self::HEADERS));
        $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true);
        $sheet->getStyle('A1:'.$lastColumn.'1')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE5EDF7');
        $sheet->getStyle('A1:'.$lastColumn.'1')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->freezePane('A2');

        $help = $spreadsheet->createSheet();
        $help->setTitle('راهنما');
        $lines = [
            '۱) هر ردیف را با «کد اموال» یا «کد انبار» به دارایی مربوط وصل کنید. اگر هر دو را بنویسید باید به یک دارایی اشاره کنند.',
            '۲) فقط سلول‌هایی را پر کنید که می‌خواهید تکمیل یا اصلاح شوند. سلول خالی یعنی مقدار قبلی دارایی تغییر نمی‌کند.',
            '۳) تاریخ را شمسی و به شکل 1405/05/16 بنویسید.',
            '۴) بهای تحصیل را به ریال و بدون واحد بنویسید.',
            '۵) اگر بهای تحصیل بیشتر از صفر باشد، تاریخ تحصیل و شماره سند تحصیل باید در همان دارایی موجود باشد.',
            '۶) عمر مفید را به سال (عدد صحیح ۱ تا ۱۰۰) و ارزش اسقاط را به ریال بنویسید.',
            '۷) تاریخ شروع استهلاک اختیاری است؛ اگر خالی باشد، تاریخ اولین تحویل دارایی به شخص مبنا قرار می‌گیرد.',
            '۸) حداکثر '.self::MAX_ROWS.' ردیف در هر فایل مجاز است.',
            '۹) اگر یک ردیف خطا داشته باشد، هیچ ردیفی ذخیره نمی‌شود.',
        ];
        foreach ($lines as $index => $line) {
            $help->setCellValue('A'.($index + 1), $line);
        }
        $help->getColumnDimension('A')->setWidth(110);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total_rows: int, valid_rows: int, error_rows: int, changed_rows: int, unchanged_rows: int, applied: bool}
     */
    public function import(
        string $path,
        User $user,
        string $changeReason,
        Request $request
    ): array {
        $spreadsheet = IOFactory::load($path);

        try {
            $sheet = $spreadsheet->getSheet(0);
            $highestRow = $sheet->getHighestDataRow();
            $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

            if ($highestRow > self::MAX_ROWS + 1) {
                throw new RuntimeException('حداکثر تعداد ردیف در هر فایل '.self::MAX_ROWS.' ردیف است.');
            }

            $columnMap = [];
            for ($col = 1; $col <= max(6, $highestColumn); $col++) {
                $header = trim((string) $sheet->getCell([$col, 1])->getFormattedValue());
                $key = $this->canonicalHeader($header);
                if ($key !== null && ! isset($columnMap[$key])) {
                    $columnMap[$key] = $col;
                }
            }

            if (! isset($columnMap['asset_code']) && ! isset($columnMap['inventory_code'])) {
                throw new RuntimeException('ستون «کد اموال» یا «کد انبار» در ردیف اول فایل پیدا نشد. قالب را دوباره دانلود کنید.');
            }

            $assetsQuery = Asset::withoutGlobalScopes()->select([
                'id',
                'company_id',
                'asset_code',
                'inventory_code',
                'title',
                'purchase_date',
                'purchase_price',
                'supplier_name',
                'acquisition_document_number',
                'useful_life_years',
                'salvage_value',
                'depreciation_start_date',
            ]);

            if (! $user->isSuperAdmin()) {
                $assetsQuery->where('company_id', $user->company_id);
            }

            $assets = $assetsQuery->get();
            $byAssetCode = [];
            $byInventoryCode = [];
            foreach ($assets as $asset) {
                $assetKey = $this->codeKey($asset->asset_code);
                if ($assetKey !== '') {
                    $byAssetCode[$assetKey][] = $asset;
                }
                $inventoryKey = $this->codeKey($asset->inventory_code);
                if ($inventoryKey !== '') {
                    $byInventoryCode[$inventoryKey][] = $asset;
                }
            }

            $rows = [];
            $plans = [];
            $seenAssetIds = [];
            $total = 0;
            $valid = 0;
            $errorRows = 0;
            $changed = 0;
            $unchanged = 0;

            for ($rowNumber = 2; $rowNumber <= $highestRow; $rowNumber++) {
                $values = [];
                foreach (array_keys(self::HEADERS) as $key) {
                    $col = $columnMap[$key] ?? null;
                    $values[$key] = $col !== null
                        ? trim((string) $sheet->getCell([$col, $rowNumber])->getFormattedValue())
                        : '';
                }

                if (implode('', $values) === '') {
                    continue;
                }

                $total++;
                $rowErrors = [];
                $assetCode = $values['asset_code'];
                $inventoryCode = $values['inventory_code'];
                $asset = null;

                if ($assetCode === '' && $inventoryCode === '') {
                    $rowErrors[] = 'کد اموال یا کد انبار الزامی است.';
                } else {
                    $byAsset = null;
                    $byInventory = null;

                    if ($assetCode !== '') {
                        $matches = $byAssetCode[$this->codeKey($assetCode)] ?? [];
                        if ($matches === []) {
                            $rowErrors[] = 'دارایی با کد اموال «'.$assetCode.'» پیدا نشد.';
                        } elseif (count($matches) > 1) {
                            $rowErrors[] = 'کد اموال «'.$assetCode.'» در چند شرکت تکراری است؛ کد انبار را هم وارد کنید.';
                        } else {
                            $byAsset = $matches[0];
                        }
                    }

                    if ($inventoryCode !== '') {
                        $matches = $byInventoryCode[$this->codeKey($inventoryCode)] ?? [];
                        if ($matches === []) {
                            $rowErrors[] = 'دارایی با کد انبار «'.$inventoryCode.'» پیدا نشد.';
                        } elseif (count($matches) > 1) {
                            $rowErrors[] = 'کد انبار «'.$inventoryCode.'» در چند شرکت تکراری است؛ کد اموال را هم وارد کنید.';
                        } else {
                            $byInventory = $matches[0];
                        }
                    }

                    if ($byAsset !== null && $byInventory !== null && (int) $byAsset->id !== (int) $byInventory->id) {
                        $rowErrors[] = 'کد اموال و کد انبار به یک دارایی اشاره نمی‌کنند.';
                    }

                    $asset = $byAsset ?? $byInventory;

                    if ($asset !== null) {
                        if (isset($seenAssetIds[$asset->id])) {
                            $rowErrors[] = 'این دارایی در ردیف '.$seenAssetIds[$asset->id].' فایل هم تکرار شده است.';
                        } else {
                            $seenAssetIds[$asset->id] = $rowNumber;
                        }
                    }
                }

                $existingDate = '';
                $existingPrice = 0.0;
                $existingDoc = '';
                $existingSupplier = '';
                $existingLife = null;
                $existingSalvage = 0.0;
                $existingStart = '';

                if ($asset !== null) {
                    $rawDate = $asset->getRawOriginal('purchase_date');
                    if ($rawDate !== null && trim((string) $rawDate) !== '') {
                        try {
                            $existingDate = Carbon::parse((string) $rawDate)->format('Y-m-d');
                        } catch (Throwable) {
                            $existingDate = '';
                        }
                    }
                    $existingPrice = (float) ($asset->getRawOriginal('purchase_price') ?? 0);
                    $existingDoc = trim((string) ($asset->getRawOriginal('acquisition_document_number') ?? ''));
                    $existingSupplier = trim((string) ($asset->getRawOriginal('supplier_name') ?? ''));
                    $lifeRaw = $asset->getRawOriginal('useful_life_years');
                    $existingLife = $lifeRaw !== null && (int) $lifeRaw > 0 ? (int) $lifeRaw : null;
                    $existingSalvage = (float) ($asset->getRawOriginal('salvage_value') ?? 0);
                    $rawStart = $asset->getRawOriginal('depreciation_start_date');
                    if ($rawStart !== null && trim((string) $rawStart) !== '') {
                        try {
                            $existingStart = Carbon::parse((string) $rawStart)->format('Y-m-d');
                        } catch (Throwable) {
                            $existingStart = '';
                        }
                    }
                }

                $newDate = $existingDate;
                $dateProvided = false;
                if ($values['purchase_date'] !== '') {
                    try {
                        $converted = JalaliDate::toGregorianDate($values['purchase_date']);
                        if ($converted === null) {
                            throw new RuntimeException('empty date');
                        }
                        $newDate = $converted;
                        $dateProvided = true;
                    } catch (Throwable) {
                        $rowErrors[] = 'تاریخ خرید/تحصیل معتبر نیست. نمونه صحیح: 1405/05/16';
                    }
                }

                $newPrice = $existingPrice;
                $priceProvided = false;
                if ($values['purchase_price'] !== '') {
                    $normalizedPrice = $this->normalizeNumber($values['purchase_price']);
                    if ($normalizedPrice === null) {
                        $rowErrors[] = 'بهای تحصیل باید عدد بزرگ‌تر یا مساوی صفر باشد.';
                    } else {
                        $newPrice = $normalizedPrice;
                        $priceProvided = true;
                    }
                }

                $newDoc = $existingDoc;
                $docProvided = false;
                if ($values['acquisition_document_number'] !== '') {
                    if (mb_strlen($values['acquisition_document_number']) > 150) {
                        $rowErrors[] = 'شماره سند تحصیل حداکثر ۱۵۰ نویسه است.';
                    } else {
                        $newDoc = $values['acquisition_document_number'];
                        $docProvided = true;
                    }
                }

                $newSupplier = $existingSupplier;
                $supplierProvided = false;
                if ($values['supplier_name'] !== '') {
                    if (mb_strlen($values['supplier_name']) > 255) {
                        $rowErrors[] = 'نام تأمین‌کننده حداکثر ۲۵۵ نویسه است.';
                    } else {
                        $newSupplier = $values['supplier_name'];
                        $supplierProvided = true;
                    }
                }

                $newLife = $existingLife;
                $lifeProvided = false;
                if ($values['useful_life_years'] !== '') {
                    $normalizedLife = trim(JalaliDate::englishDigits($values['useful_life_years']));
                    if (preg_match('/^\d+$/', $normalizedLife) !== 1
                        || (int) $normalizedLife < 1
                        || (int) $normalizedLife > 100) {
                        $rowErrors[] = 'عمر مفید باید عدد صحیح بین ۱ تا ۱۰۰ سال باشد.';
                    } else {
                        $newLife = (int) $normalizedLife;
                        $lifeProvided = true;
                    }
                }

                $newSalvage = $existingSalvage;
                $salvageProvided = false;
                if ($values['salvage_value'] !== '') {
                    $normalizedSalvage = $this->normalizeNumber($values['salvage_value']);
                    if ($normalizedSalvage === null) {
                        $rowErrors[] = 'ارزش اسقاط باید عدد بزرگ‌تر یا مساوی صفر باشد.';
                    } else {
                        $newSalvage = $normalizedSalvage;
                        $salvageProvided = true;
                    }
                }

                $newStart = $existingStart;
                $startProvided = false;
                if ($values['depreciation_start_date'] !== '') {
                    try {
                        $convertedStart = JalaliDate::toGregorianDate($values['depreciation_start_date']);
                        if ($convertedStart === null) {
                            throw new RuntimeException('empty start date');
                        }
                        $newStart = $convertedStart;
                        $startProvided = true;
                    } catch (Throwable) {
                        $rowErrors[] = 'تاریخ شروع استهلاک معتبر نیست. نمونه صحیح: 1405/05/16';
                    }
                }

                if ($asset !== null && $rowErrors === [] && $newSalvage > $newPrice) {
                    $rowErrors[] = 'ارزش اسقاط نمی‌تواند بیشتر از بهای تحصیل باشد.';
                }

                if ($asset !== null && $rowErrors === [] && $newPrice > 0) {
                    if ($newDate === '') {
                        $rowErrors[] = 'برای دارایی دارای مبلغ، تاریخ تحصیل الزامی است.';
                    }
                    if ($newDoc === '') {
                        $rowErrors[] = 'برای دارایی دارای مبلغ، شماره سند خرید/تحصیل الزامی است.';
                    }
                }

                $changes = [];
                if ($asset !== null && $rowErrors === []) {
                    if ($priceProvided && abs($newPrice - $existingPrice) > 0.00001) {
                        $changes[] = 'بهای تحصیل';
                    }
                    if ($dateProvided && $newDate !== $existingDate) {
                        $changes[] = 'تاریخ تحصیل';
                    }
                    if ($docProvided && $newDoc !== $existingDoc) {
                        $changes[] = 'شماره سند تحصیل';
                    }
                    if ($supplierProvided && $newSupplier !== $existingSupplier) {
                        $changes[] = 'تأمین‌کننده';
                    }
                    if ($lifeProvided && $newLife !== $existingLife) {
                        $changes[] = 'عمر مفید';
                    }
                    if ($salvageProvided && abs($newSalvage - $existingSalvage) > 0.00001) {
                        $changes[] = 'ارزش اسقاط';
                    }
                    if ($startProvided && $newStart !== $existingStart) {
                        $changes[] = 'تاریخ شروع استهلاک';
                    }
                }

                $validRow = $rowErrors === [];
                if ($validRow) {
                    $valid++;
                    if ($changes !== []) {
                        $updates = [];
                        if (in_array('بهای تحصیل', $changes, true)) {
                            $updates['purchase_price'] = $newPrice;
                        }
                        if (in_array('تاریخ تحصیل', $changes, true)) {
                            $updates['purchase_date'] = $newDate;
                        }
                        if (in_array('شماره سند تحصیل', $changes, true)) {
                            $updates['acquisition_document_number'] = $newDoc === '' ? null : $newDoc;
                        }
                        if (in_array('تأمین‌کننده', $changes, true)) {
                            $updates['supplier_name'] = $newSupplier === '' ? null : $newSupplier;
                        }
                        if (in_array('عمر مفید', $changes, true)) {
                            $updates['useful_life_years'] = $newLife;
                        }
                        if (in_array('ارزش اسقاط', $changes, true)) {
                            $updates['salvage_value'] = $newSalvage;
                        }
                        if (in_array('تاریخ شروع استهلاک', $changes, true)) {
                            $updates['depreciation_start_date'] = $newStart === '' ? null : $newStart;
                        }

                        if ($updates !== []) {
                            $changed++;
                            $plans[] = [
                                'asset_id' => (int) $asset->id,
                                'updates' => $updates,
                            ];
                        } else {
                            $unchanged++;
                        }
                    } else {
                        $unchanged++;
                    }
                } else {
                    $errorRows++;
                }

                $rows[] = [
                    'excel_row' => $rowNumber,
                    'asset_code' => $assetCode !== '' ? $assetCode : (string) ($asset?->asset_code ?? ''),
                    'inventory_code' => $inventoryCode !== '' ? $inventoryCode : (string) ($asset?->inventory_code ?? ''),
                    'title' => (string) ($asset?->title ?? '-'),
                    'changes' => $changes,
                    'valid' => $validRow,
                    'errors' => $rowErrors,
                ];
            }

            if ($total === 0) {
                throw new RuntimeException('هیچ ردیف داده‌ای در فایل پیدا نشد.');
            }

            $applied = false;

            if ($errorRows === 0 && $plans !== []) {
                DB::transaction(function () use ($plans, $changeReason, $request, $user): void {
                    $auditLog = app(AuditLogService::class);

                    foreach ($plans as $plan) {
                        $locked = Asset::withoutGlobalScopes()
                            ->lockForUpdate()
                            ->findOrFail($plan['asset_id']);

                        if (! $user->isSuperAdmin() && (int) $locked->company_id !== (int) $user->company_id) {
                            throw new RuntimeException('دسترسی به یکی از دارایی‌ها وجود ندارد.');
                        }

                        $old = $this->snapshot($locked);
                        $locked->forceFill($plan['updates'])->save();
                        $new = $this->snapshot($locked->fresh());
                        $new['change_reason'] = $changeReason;
                        $new['source'] = 'excel_import';

                        $auditLog->log(
                            'asset.financial_updated',
                            $locked,
                            $old,
                            $new,
                            'اطلاعات مالی دارایی از فایل اکسل تکمیل شد. علت: '.$changeReason,
                            $request,
                            $user
                        );
                    }
                });

                $applied = true;
            }

            return [
                'rows' => $rows,
                'total_rows' => $total,
                'valid_rows' => $valid,
                'error_rows' => $errorRows,
                'changed_rows' => $changed,
                'unchanged_rows' => $unchanged,
                'applied' => $applied,
            ];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Asset $asset): array
    {
        return [
            'purchase_date' => $asset->getRawOriginal('purchase_date'),
            'purchase_price' => $asset->getRawOriginal('purchase_price'),
            'supplier_name' => $asset->getRawOriginal('supplier_name'),
            'acquisition_document_number' => $asset->getRawOriginal('acquisition_document_number'),
            'useful_life_years' => $asset->getRawOriginal('useful_life_years'),
            'salvage_value' => $asset->getRawOriginal('salvage_value'),
            'depreciation_start_date' => $asset->getRawOriginal('depreciation_start_date'),
        ];
    }

    private function canonicalHeader(string $header): ?string
    {
        if ($header === '') {
            return null;
        }

        $normalized = $this->normalizeText($header);

        foreach (self::HEADER_ALIASES as $alias => $key) {
            if ($this->normalizeText($alias) === $normalized) {
                return $key;
            }
        }

        return null;
    }

    private function normalizeText(string $value): string
    {
        $value = str_replace(
            ['ي', 'ك', 'ة', 'أ', 'إ', 'آ'],
            ['ی', 'ک', 'ه', 'ا', 'ا', 'ا'],
            trim($value)
        );

        return str_replace(["\u{200C}", ' ', '(', ')', '-', '_', "\u{00A0}"], '', $value);
    }

    private function codeKey(mixed $value): string
    {
        return mb_strtolower(trim(JalaliDate::englishDigits((string) $value)));
    }

    private function normalizeNumber(string $value): ?float
    {
        $value = trim(JalaliDate::englishDigits($value));
        $value = str_replace([',', '٬', ' ', "\u{00A0}", 'ریال'], '', $value);

        if ($value === '' || preg_match('/^\d+(\.\d+)?$/', $value) !== 1) {
            return null;
        }

        return (float) $value;
    }
}
