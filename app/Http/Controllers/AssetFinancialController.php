<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\AssetDepreciationService;
use App\Services\AuditLogService;
use App\Services\BulkImport\AssetFinancialImportService;
use App\Services\RoleAccessService;
use App\Support\JalaliDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AssetFinancialController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureFinancialEdit($request);

        return view('assets.financial-index', $this->listData($request));
    }

    public function template(
        Request $request,
        AssetFinancialImportService $service
    ): BinaryFileResponse {
        $this->ensureFinancialEdit($request);

        $spreadsheet = $service->template();
        $directory = storage_path('app/tmp/financial-control');

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $path = $directory.DIRECTORY_SEPARATOR
            .'financial-control-'.now()->format('Ymd-His-u').'.xlsx';

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return response()->download($path, 'financial-control-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function import(
        Request $request,
        AssetFinancialImportService $service
    ): View {
        $this->ensureFinancialEdit($request);

        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
            'change_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'file.required' => 'فایل اکسل را انتخاب کنید.',
            'file.mimes' => 'فقط فایل با پسوند xlsx پذیرفته می‌شود.',
            'file.max' => 'حجم فایل حداکثر ۱۰ مگابایت است.',
            'change_reason.required' => 'علت تکمیل یا اصلاح اطلاعات مالی را وارد کنید.',
            'change_reason.min' => 'علت تغییر باید حداقل ۵ نویسه باشد.',
        ]);

        try {
            $result = $service->import(
                $request->file('file')->getRealPath(),
                $request->user(),
                trim($data['change_reason']),
                $request
            );
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'file' => 'فایل اکسل قابل بررسی نیست: '.$e->getMessage(),
            ]);
        }

        $viewData = $this->listData($request);
        $viewData['importResult'] = $result;

        return view('assets.financial-index', $viewData);
    }

    public function edit(
        Request $request,
        Asset $asset,
        AssetDepreciationService $depreciationService
    ): View {
        $this->ensureVisible($request, $asset);

        $depreciation = $depreciationService->calculate(
            $asset,
            $depreciationService->firstDeliveryDate($asset)
        );

        return view('assets.financial-edit', compact('asset', 'depreciation'));
    }

    public function update(
        Request $request,
        Asset $asset,
        AuditLogService $auditLog
    ): RedirectResponse {
        $this->ensureVisible($request, $asset);

        $data = $request->validate([
            'purchase_date' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    try {
                        JalaliDate::toGregorianDate(is_string($value) ? $value : null);
                    } catch (\Throwable) {
                        $fail('تاریخ تحصیل معتبر نیست. نمونه صحیح: 1405/05/16');
                    }
                },
            ],
            'purchase_price' => ['required', 'numeric', 'min:0'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'acquisition_document_number' => ['nullable', 'string', 'max:150'],
            'useful_life_years' => ['nullable', 'integer', 'min:1', 'max:100'],
            'salvage_value' => ['nullable', 'numeric', 'min:0'],
            'depreciation_start_date' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    try {
                        JalaliDate::toGregorianDate(is_string($value) ? $value : null);
                    } catch (\Throwable) {
                        $fail('تاریخ شروع استهلاک معتبر نیست. نمونه صحیح: 1405/05/16');
                    }
                },
            ],
            'change_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $salvageValue = (float) ($data['salvage_value'] ?? 0);
        if ($salvageValue > (float) $data['purchase_price']) {
            throw ValidationException::withMessages([
                'salvage_value' => 'ارزش اسقاط نمی‌تواند بیشتر از بهای تحصیل باشد.',
            ]);
        }

        if ((float) $data['purchase_price'] > 0) {
            if (trim((string) ($data['purchase_date'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'purchase_date' => 'برای دارایی دارای مبلغ، تاریخ تحصیل الزامی است.',
                ]);
            }
            if (trim((string) ($data['acquisition_document_number'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'acquisition_document_number' => 'برای دارایی دارای مبلغ، شماره سند خرید/تحصیل الزامی است.',
                ]);
            }
        }

        $normalized = [
            'purchase_date' => JalaliDate::toGregorianDate($data['purchase_date'] ?? null),
            'purchase_price' => $data['purchase_price'],
            'supplier_name' => $this->nullableString($data['supplier_name'] ?? null),
            'acquisition_document_number' => $this->nullableString($data['acquisition_document_number'] ?? null),
            'useful_life_years' => isset($data['useful_life_years']) && $data['useful_life_years'] !== ''
                ? (int) $data['useful_life_years']
                : null,
            'salvage_value' => $salvageValue,
            'depreciation_start_date' => JalaliDate::toGregorianDate($data['depreciation_start_date'] ?? null),
        ];

        $changeReason = trim($data['change_reason']);

        DB::transaction(function () use ($request, $asset, $normalized, $changeReason, $auditLog): void {
            $locked = Asset::withoutGlobalScopes()->lockForUpdate()->findOrFail($asset->id);
            $this->ensureVisible($request, $locked);
            $old = $this->snapshot($locked);

            $locked->forceFill($normalized)->save();
            $new = $this->snapshot($locked->fresh());
            $new['change_reason'] = $changeReason;

            $auditLog->log(
                'asset.financial_updated',
                $locked,
                $old,
                $new,
                'اطلاعات مالی و مستند خرید/تحصیل دارایی ویرایش شد. علت: '.$changeReason,
                $request,
                $request->user()
            );
        });

        return redirect()->route('assets.show', $asset)
            ->with('success', 'اطلاعات مالی دارایی با ثبت کامل سابقه به‌روزرسانی شد.');
    }

    /**
     * @return array{rows: mixed, summary: array<string, int>, status: string, search: string}
     */
    private function listData(Request $request): array
    {
        $user = $request->user();

        $status = (string) $request->query('status', 'incomplete');
        if (! in_array($status, ['all', 'incomplete', 'complete'], true)) {
            $status = 'incomplete';
        }

        $search = trim((string) $request->query('q', ''));

        $baseQuery = Asset::withoutGlobalScopes();

        if (! $user->isSuperAdmin()) {
            $baseQuery->where('company_id', $user->company_id);
        }

        if ($search !== '') {
            $baseQuery->where(function ($query) use ($search): void {
                $term = '%'.$search.'%';
                $query
                    ->whereLike('asset_code', $term)
                    ->orWhereLike('inventory_code', $term)
                    ->orWhereLike('title', $term)
                    ->orWhereLike('serial_number', $term);
            });
        }

        $completeSql = "(purchase_price IS NOT NULL AND purchase_price > 0"
            .' AND purchase_date IS NOT NULL'
            ." AND acquisition_document_number IS NOT NULL AND TRIM(acquisition_document_number) <> '')";

        $allCount = (clone $baseQuery)->count();
        $completeCount = (clone $baseQuery)->whereRaw($completeSql)->count();

        $summary = [
            'all' => $allCount,
            'incomplete' => $allCount - $completeCount,
            'complete' => $completeCount,
        ];

        $filteredQuery = clone $baseQuery;

        if ($status === 'complete') {
            $filteredQuery->whereRaw($completeSql);
        } elseif ($status === 'incomplete') {
            $filteredQuery->whereRaw('NOT '.$completeSql);
        }

        $rows = $filteredQuery
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(function (Asset $asset): array {
                $rawDate = $asset->getRawOriginal('purchase_date');
                $rawPrice = (float) ($asset->getRawOriginal('purchase_price') ?? 0);
                $document = trim((string) ($asset->getRawOriginal('acquisition_document_number') ?? ''));

                $missing = [];
                if ($rawDate === null || trim((string) $rawDate) === '') {
                    $missing[] = 'تاریخ تحصیل';
                }
                if ($rawPrice <= 0) {
                    $missing[] = 'بهای تحصیل';
                }
                if ($document === '') {
                    $missing[] = 'شماره سند تحصیل';
                }

                return [
                    'asset' => $asset,
                    'missing' => $missing,
                    'complete' => $missing === [],
                ];
            });

        return compact('rows', 'summary', 'status', 'search');
    }

    private function ensureFinancialEdit(Request $request): void
    {
        $user = $request->user();

        if (! app(RoleAccessService::class)->financialEdit($user)) {
            abort(403);
        }

        if (! $user->isSuperAdmin() && $user->company_id === null) {
            abort(403);
        }
    }

    private function ensureVisible(Request $request, Asset $asset): void
    {
        $user = $request->user();
        if (! app(RoleAccessService::class)->financialEdit($user)) {
            abort(403);
        }
        if (! $user->isSuperAdmin() && (int) $user->company_id !== (int) $asset->company_id) {
            abort(404);
        }
    }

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

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
