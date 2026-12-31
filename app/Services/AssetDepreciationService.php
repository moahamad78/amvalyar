<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetTransaction;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Straight-line depreciation (خط مستقیم) on a monthly basis.
 *
 * Depreciation starts from the first handover of the asset to a person
 * (delivery/transfer transaction with an employee or user recipient).
 * A manual start date on the asset overrides this default.
 */
final class AssetDepreciationService
{
    public const STATUS_NOT_CONFIGURED = 'not_configured';

    public const STATUS_NOT_STARTED = 'not_started';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FULLY_DEPRECIATED = 'fully_depreciated';

    public const STATUS_LABELS = [
        self::STATUS_NOT_CONFIGURED => 'بدون محاسبه',
        self::STATUS_NOT_STARTED => 'هنوز تحویل نشده',
        self::STATUS_ACTIVE => 'در حال استهلاک',
        self::STATUS_FULLY_DEPRECIATED => 'کاملاً مستهلک',
    ];

    /**
     * Earliest handover to a person for each asset.
     *
     * @param  list<int>  $assetIds
     * @return array<int, string> asset id => Y-m-d
     */
    public function firstDeliveryDates(array $assetIds): array
    {
        if ($assetIds === []) {
            return [];
        }

        $timezone = (string) config('app.display_timezone', 'Asia/Tehran');

        return AssetTransaction::withoutGlobalScopes()
            ->whereIn('asset_id', $assetIds)
            ->whereIn('type', ['delivery', 'transfer'])
            ->where(function ($query): void {
                $query->whereNotNull('to_employee_id')
                    ->orWhereNotNull('to_user_id');
            })
            ->selectRaw('asset_id, MIN(created_at) AS first_delivered_at')
            ->groupBy('asset_id')
            ->pluck('first_delivered_at', 'asset_id')
            ->mapWithKeys(function ($value, $key) use ($timezone): array {
                try {
                    $date = Carbon::parse((string) $value)->setTimezone($timezone)->format('Y-m-d');
                } catch (Throwable) {
                    return [];
                }

                return [(int) $key => $date];
            })
            ->all();
    }

    public function firstDeliveryDate(Asset $asset): ?string
    {
        return $this->firstDeliveryDates([(int) $asset->id])[(int) $asset->id] ?? null;
    }

    /**
     * @return array{
     *     status: string,
     *     status_label: string,
     *     start_date: ?string,
     *     start_source: ?string,
     *     useful_life_years: ?int,
     *     purchase_price: float,
     *     salvage_value: float,
     *     depreciable_amount: float,
     *     annual_depreciation: float,
     *     monthly_depreciation: float,
     *     elapsed_months: int,
     *     remaining_months: int,
     *     accumulated_depreciation: float,
     *     book_value: float,
     *     depreciation_percentage: int
     * }
     */
    public function calculate(
        Asset $asset,
        ?string $firstDeliveryDate = null,
        ?CarbonInterface $asOf = null
    ): array {
        $timezone = (string) config('app.display_timezone', 'Asia/Tehran');
        $asOfDate = $asOf !== null
            ? Carbon::instance($asOf)->setTimezone($timezone)->startOfDay()
            : Carbon::now($timezone)->startOfDay();

        $price = max(0.0, (float) ($asset->getRawOriginal('purchase_price') ?? 0));
        $salvage = max(0.0, (float) ($asset->getRawOriginal('salvage_value') ?? 0));
        $base = max(0.0, $price - $salvage);

        $lifeRaw = $asset->getRawOriginal('useful_life_years');
        $life = $lifeRaw !== null && (int) $lifeRaw > 0 ? (int) $lifeRaw : null;

        $storedStart = $asset->getRawOriginal('depreciation_start_date');
        $startDate = null;
        $startSource = null;

        if ($storedStart !== null && trim((string) $storedStart) !== '') {
            try {
                $startDate = Carbon::parse((string) $storedStart)->format('Y-m-d');
                $startSource = 'manual';
            } catch (Throwable) {
                $startDate = null;
            }
        }

        if ($startDate === null && $firstDeliveryDate !== null && trim($firstDeliveryDate) !== '') {
            try {
                $startDate = Carbon::parse($firstDeliveryDate)->format('Y-m-d');
                $startSource = 'delivery';
            } catch (Throwable) {
                $startDate = null;
            }
        }

        $annual = $life !== null && $base > 0 ? $base / $life : 0.0;
        $monthly = $annual / 12;
        $totalMonths = $life !== null ? $life * 12 : 0;
        $elapsedMonths = 0;
        $remainingMonths = $totalMonths;
        $accumulated = 0.0;

        if ($price > 0 && $life !== null && $base <= 0) {
            $status = self::STATUS_FULLY_DEPRECIATED;
            $remainingMonths = 0;
        } elseif ($price > 0 && $life !== null && $startDate === null) {
            $status = self::STATUS_NOT_STARTED;
        } elseif ($price > 0 && $life !== null && $base > 0 && $startDate !== null) {
            $start = Carbon::parse($startDate)->startOfDay();

            if ($asOfDate->gte($start)) {
                $elapsedMonths = ($asOfDate->year - $start->year) * 12
                    + ($asOfDate->month - $start->month);
                if ($asOfDate->day < $start->day) {
                    $elapsedMonths--;
                }
                $elapsedMonths = max(0, $elapsedMonths);
            }

            $remainingMonths = max(0, $totalMonths - $elapsedMonths);
            $accumulated = min($base, $monthly * $elapsedMonths);
            $status = $elapsedMonths >= $totalMonths
                ? self::STATUS_FULLY_DEPRECIATED
                : self::STATUS_ACTIVE;
        } else {
            $status = self::STATUS_NOT_CONFIGURED;
        }

        $accumulated = round($accumulated, 2);
        $bookValue = round(max(0.0, $price - $accumulated), 2);
        $percentage = $base > 0
            ? min(100, (int) round($accumulated / $base * 100))
            : 0;

        return [
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status] ?? $status,
            'start_date' => $startDate,
            'start_source' => $startSource,
            'useful_life_years' => $life,
            'purchase_price' => round($price, 2),
            'salvage_value' => round($salvage, 2),
            'depreciable_amount' => round($base, 2),
            'annual_depreciation' => round($annual, 2),
            'monthly_depreciation' => round($monthly, 2),
            'elapsed_months' => $elapsedMonths,
            'remaining_months' => $remainingMonths,
            'accumulated_depreciation' => $accumulated,
            'book_value' => $bookValue,
            'depreciation_percentage' => $percentage,
        ];
    }
}
