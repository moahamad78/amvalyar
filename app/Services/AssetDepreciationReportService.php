<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Site;
use App\Support\JalaliDate;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Shared data source for the depreciation page, the depreciation report in the
 * reports center and both Excel/print exports.
 *
 * Every asset row is linked to its current holder (personnel / organizational
 * unit), site/building and location so totals can be grouped and reported from
 * any of those dimensions.
 */
final class AssetDepreciationReportService
{
    public const GROUPS = [
        'department' => 'واحد سازمانی / بخش',
        'site' => 'سایت / ساختمان',
        'location' => 'موقعیت مکانی',
        'employee' => 'پرسنل (تحویل‌گیرنده)',
        'status' => 'وضعیت استهلاک',
    ];

    public static function statusFilters(): array
    {
        return ['all', 'active', 'fully_depreciated', 'without'];
    }

    /**
     * @return array<string, mixed>
     */
    public function validate(Request $request): array
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(self::statusFilters())],
            'q' => ['nullable', 'string', 'max:100'],
            'site_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'company_id' => ['nullable', 'integer', 'min:1'],
            'group' => ['nullable', Rule::in(array_keys(self::GROUPS))],
            'as_of' => ['nullable', 'string', 'max:10'],
        ]);

        $data['status'] = in_array($data['status'] ?? 'all', self::statusFilters(), true)
            ? ($data['status'] ?? 'all')
            : 'all';
        $data['q'] = trim((string) ($data['q'] ?? ''));
        $data['group'] = array_key_exists((string) ($data['group'] ?? ''), self::GROUPS)
            ? (string) $data['group']
            : 'department';

        if (! empty($data['as_of'])) {
            try {
                $gregorian = JalaliDate::toGregorianDate($data['as_of']);
                if (! $gregorian) {
                    throw new \InvalidArgumentException;
                }
                $data['as_of_gregorian'] = $gregorian;
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'as_of' => 'تاریخ شمسی معتبر وارد کنید. نمونه: 1405/10/11',
                ]);
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Request $request, bool $paginate = true): array
    {
        $user = $request->user();
        $filters = $this->validate($request);
        $service = app(AssetDepreciationService::class);

        $asOf = isset($filters['as_of_gregorian'])
            ? Carbon::parse($filters['as_of_gregorian'], 'Asia/Tehran')
            : null;

        $query = Asset::withoutGlobalScopes()->select([
            'id',
            'company_id',
            'asset_category_id',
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
            'custody_employee_id',
            'custody_department_id',
            'current_site_id',
            'current_location_id',
        ]);

        if (! $user->isSuperAdmin()) {
            $query->where('company_id', $user->company_id);
        } elseif (! empty($filters['company_id'])) {
            $query->where('company_id', (int) $filters['company_id']);
        }

        $columnMap = [
            'site_id' => 'current_site_id',
            'department_id' => 'custody_department_id',
            'employee_id' => 'custody_employee_id',
            'location_id' => 'current_location_id',
            'category_id' => 'asset_category_id',
        ];

        foreach ($columnMap as $key => $column) {
            if (! empty($filters[$key])) {
                $query->where($column, (int) $filters[$key]);
            }
        }

        if ($filters['q'] !== '') {
            $term = '%'.$filters['q'].'%';
            $query->where(function ($searchQuery) use ($term): void {
                $searchQuery
                    ->whereLike('asset_code', $term)
                    ->orWhereLike('inventory_code', $term)
                    ->orWhereLike('title', $term)
                    ->orWhereLike('serial_number', $term);
            });
        }

        $assets = $query
            ->with(['custodyEmployee', 'custodyDepartment', 'currentSite', 'currentLocation', 'category'])
            ->orderBy('title')
            ->orderBy('id')
            ->get();

        $deliveryDates = $service->firstDeliveryDates(
            $assets->pluck('id')->map(fn ($id): int => (int) $id)->all()
        );

        $allRows = $assets->map(function (Asset $asset) use ($service, $deliveryDates, $asOf): array {
            $delivery = $deliveryDates[(int) $asset->id] ?? null;

            return [
                'asset' => $asset,
                'depreciation' => $service->calculate($asset, $delivery, $asOf),
            ];
        })->values();

        $filtered = $allRows->filter(function (array $row) use ($filters): bool {
            $rowStatus = $row['depreciation']['status'];

            return match ($filters['status']) {
                'active' => $rowStatus === AssetDepreciationService::STATUS_ACTIVE,
                'fully_depreciated' => $rowStatus === AssetDepreciationService::STATUS_FULLY_DEPRECIATED,
                'without' => in_array($rowStatus, [
                    AssetDepreciationService::STATUS_NOT_CONFIGURED,
                    AssetDepreciationService::STATUS_NOT_STARTED,
                ], true),
                default => true,
            };
        })->values();

        $summary = $this->summarize($filtered);
        $groups = $this->groupRows($filtered, $filters['group']);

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
            'groups' => $groups,
            'group' => $filters['group'],
            'groupsCatalog' => self::GROUPS,
            'filters' => $filters,
            'status' => $filters['status'],
            'search' => $filters['q'],
            'asOf' => $asOf,
            ...$this->options($request, $filters),
        ];
    }

    /**
     * @param  Collection<int, array{asset: Asset, depreciation: array<string, mixed>}>  $rows
     * @return array<string, int|float>
     */
    private function summarize(Collection $rows): array
    {
        return [
            'all' => $rows->count(),
            'active' => $rows->filter(fn (array $row): bool => $row['depreciation']['status'] === AssetDepreciationService::STATUS_ACTIVE)->count(),
            'fully_depreciated' => $rows->filter(fn (array $row): bool => $row['depreciation']['status'] === AssetDepreciationService::STATUS_FULLY_DEPRECIATED)->count(),
            'without' => $rows->filter(fn (array $row): bool => in_array($row['depreciation']['status'], [
                AssetDepreciationService::STATUS_NOT_CONFIGURED,
                AssetDepreciationService::STATUS_NOT_STARTED,
            ], true))->count(),
            'purchase_value' => round((float) $rows->sum(fn (array $row): float => $row['depreciation']['purchase_price']), 2),
            'salvage_value' => round((float) $rows->sum(fn (array $row): float => $row['depreciation']['salvage_value']), 2),
            'annual_depreciation' => round((float) $rows->sum(fn (array $row): float => $row['depreciation']['annual_depreciation']), 2),
            'monthly_depreciation' => round((float) $rows->sum(fn (array $row): float => $row['depreciation']['monthly_depreciation']), 2),
            'accumulated_depreciation' => round((float) $rows->sum(fn (array $row): float => $row['depreciation']['accumulated_depreciation']), 2),
            'book_value' => round((float) $rows->sum(fn (array $row): float => $row['depreciation']['book_value']), 2),
        ];
    }

    /**
     * @param  Collection<int, array{asset: Asset, depreciation: array<string, mixed>}>  $rows
     * @return list<array<string, mixed>>
     */
    private function groupRows(Collection $rows, string $group): array
    {
        $buckets = [];

        foreach ($rows as $row) {
            $asset = $row['asset'];
            $depreciation = $row['depreciation'];

            [$key, $label] = match ($group) {
                'site' => [(string) ($asset->current_site_id ?? 'none'), $asset->currentSite?->name ?? 'بدون سایت'],
                'location' => [(string) ($asset->current_location_id ?? 'none'), $asset->currentLocation?->name ?? 'بدون موقعیت'],
                'employee' => [(string) ($asset->custody_employee_id ?? 'none'), $asset->custodyEmployee?->display_name ?? 'بدون پرسنل'],
                'status' => [$depreciation['status'], $depreciation['status_label']],
                default => [(string) ($asset->custody_department_id ?? 'none'), $asset->custodyDepartment?->name ?? 'بدون واحد'],
            };

            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'key' => $key,
                    'label' => $label,
                    'count' => 0,
                    'active' => 0,
                    'fully_depreciated' => 0,
                    'without' => 0,
                    'purchase_value' => 0.0,
                    'accumulated_depreciation' => 0.0,
                    'book_value' => 0.0,
                    'annual_depreciation' => 0.0,
                ];
            }

            $buckets[$key]['count']++;
            $buckets[$key]['purchase_value'] += $depreciation['purchase_price'];
            $buckets[$key]['accumulated_depreciation'] += $depreciation['accumulated_depreciation'];
            $buckets[$key]['book_value'] += $depreciation['book_value'];
            $buckets[$key]['annual_depreciation'] += $depreciation['annual_depreciation'];

            if ($depreciation['status'] === AssetDepreciationService::STATUS_ACTIVE) {
                $buckets[$key]['active']++;
            } elseif ($depreciation['status'] === AssetDepreciationService::STATUS_FULLY_DEPRECIATED) {
                $buckets[$key]['fully_depreciated']++;
            } else {
                $buckets[$key]['without']++;
            }
        }

        $totalPurchase = array_sum(array_column($buckets, 'purchase_value'));

        $result = array_map(function (array $bucket) use ($totalPurchase): array {
            $bucket['share'] = $totalPurchase > 0
                ? round(100 * $bucket['purchase_value'] / $totalPurchase, 1)
                : 0.0;
            $bucket['purchase_value'] = round((float) $bucket['purchase_value'], 2);
            $bucket['accumulated_depreciation'] = round((float) $bucket['accumulated_depreciation'], 2);
            $bucket['book_value'] = round((float) $bucket['book_value'], 2);
            $bucket['annual_depreciation'] = round((float) $bucket['annual_depreciation'], 2);

            return $bucket;
        }, $buckets);

        usort($result, fn (array $a, array $b): int => $b['purchase_value'] <=> $a['purchase_value']);

        return array_values($result);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function options(Request $request, array $filters): array
    {
        $user = $request->user();
        $companyId = $user->isSuperAdmin()
            ? (! empty($filters['company_id']) ? (int) $filters['company_id'] : null)
            : (int) $user->company_id;

        $scope = function ($query) use ($companyId): void {
            if ($companyId !== null) {
                $query->where('company_id', $companyId);
            }
        };

        $sites = Site::withoutGlobalScopes()->where($scope)->orderBy('name')->get(['id', 'name']);

        return [
            'sites' => $sites,
            'departments' => Department::withoutGlobalScopes()->where($scope)->orderBy('name')->get(['id', 'name']),
            'locations' => Location::withoutGlobalScopes()->where($scope)->orderBy('name')->get(['id', 'name']),
            'employees' => Employee::withoutGlobalScopes()->where($scope)->orderBy('display_name')->get(['id', 'display_name', 'personnel_code']),
            // Categories are shared across tenant companies in this schema.
            'categories' => AssetCategory::withoutGlobalScopes()->orderBy('name')->get(['id', 'name']),
            'companies' => $user->isSuperAdmin() ? Company::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ];
    }
}
