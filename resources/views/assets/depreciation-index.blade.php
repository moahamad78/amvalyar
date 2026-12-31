@extends('layouts.app')

@section('title', 'استهلاک اموال')

@section('content')

@php
    $statusClasses = [
        'active' => 'bg-primary-subtle text-primary border border-primary-subtle',
        'fully_depreciated' => 'bg-success-subtle text-success border border-success-subtle',
        'not_started' => 'bg-warning-subtle text-warning border border-warning-subtle',
        'not_configured' => 'bg-light text-dark border',
    ];
@endphp

<div class="container py-2">

    <x-page-header
        eyebrow="کنترل مالی"
        title="استهلاک اموال"
        subtitle="محاسبه استهلاک خط مستقیم بر اساس عمر مفید و تاریخ تحویل دارایی به شخص"
    >
        <x-slot:actions>
            <a href="{{ route('assets.depreciation.export', request()->query()) }}" class="btn btn-outline-primary">
                <i class="bi bi-file-earmark-excel" aria-hidden="true"></i>
                خروجی Excel
            </a>
            <a href="{{ route('assets.financial.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                بازگشت به کنترل مالی
            </a>
        </x-slot:actions>
    </x-page-header>

    @include('partials.alerts')

    <div class="asset-note mb-4">
        <i class="bi bi-calculator" aria-hidden="true"></i>
        <div>
            روش محاسبه: خط مستقیم و ماهانه. مبلغ قابل استهلاک برابر بهای تحصیل منهای ارزش اسقاط است و بر عمر مفید (سال) تقسیم می‌شود.
            شروع استهلاک، تاریخ اولین تحویل دارایی به شخص است؛ اگر در فرم کنترل مالی تاریخ شروع دستی ثبت شده باشد، همان مبنا قرار می‌گیرد.
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted">کل دارایی‌ها</div>
                    <div class="fs-4 fw-bold">{{ number_format($summary['all']) }}</div>
                    <div class="small text-muted mt-1">
                        در حال استهلاک: {{ number_format($summary['active']) }}
                        — کاملاً مستهلک: {{ number_format($summary['fully_depreciated']) }}
                        — بدون محاسبه: {{ number_format($summary['without']) }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted">ارزش خرید کل (ریال)</div>
                    <div class="fs-4 fw-bold">{{ number_format($summary['purchase_value']) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted">استهلاک انباشته تا امروز (ریال)</div>
                    <div class="fs-4 fw-bold text-danger">{{ number_format($summary['accumulated_depreciation']) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted">ارزش دفتری کل (ریال)</div>
                    <div class="fs-4 fw-bold text-success">{{ number_format($summary['book_value']) }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label" for="depreciationSearch">جستجو</label>
                    <input type="text" id="depreciationSearch" name="q" class="form-control"
                           value="{{ $search }}" placeholder="عنوان، کد اموال، کد انبار یا شماره سریال">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="depreciationStatus">وضعیت استهلاک</label>
                    <select id="depreciationStatus" name="status" class="form-select">
                        <option value="all" @selected($status === 'all')>همه</option>
                        <option value="active" @selected($status === 'active')>در حال استهلاک</option>
                        <option value="fully_depreciated" @selected($status === 'fully_depreciated')>کاملاً مستهلک</option>
                        <option value="without" @selected($status === 'without')>بدون محاسبه یا هنوز تحویل نشده</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">اعمال فیلتر</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>کد اموال</th>
                        <th>کد انبار</th>
                        <th>عنوان</th>
                        <th>تاریخ تحصیل</th>
                        <th>بهای تحصیل (ریال)</th>
                        <th>عمر مفید (سال)</th>
                        <th>شروع استهلاک</th>
                        <th>استهلاک سالانه</th>
                        <th>استهلاک انباشته</th>
                        <th>ارزش دفتری</th>
                        <th style="min-width:180px;">وضعیت</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($rows as $row)
                        @php
                            $asset = $row['asset'];
                            $dep = $row['depreciation'];
                        @endphp
                        <tr>
                            <td dir="ltr">{{ $asset->getRawOriginal('asset_code') ?: '-' }}</td>
                            <td dir="ltr">{{ $asset->getRawOriginal('inventory_code') ?: '-' }}</td>
                            <td>{{ $asset->title }}</td>
                            <td>{{ \App\Support\JalaliDate::date($asset->getRawOriginal('purchase_date')) }}</td>
                            <td>{{ $dep['purchase_price'] > 0 ? number_format($dep['purchase_price']) : '-' }}</td>
                            <td>{{ $dep['useful_life_years'] ?? '-' }}</td>
                            <td>
                                @if($dep['start_date'])
                                    {{ \App\Support\JalaliDate::date($dep['start_date']) }}
                                    <div class="small text-muted">
                                        {{ $dep['start_source'] === 'manual' ? 'تاریخ دستی' : 'اولین تحویل به شخص' }}
                                    </div>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>{{ $dep['annual_depreciation'] > 0 ? number_format($dep['annual_depreciation']) : '-' }}</td>
                            <td>{{ $dep['accumulated_depreciation'] > 0 ? number_format($dep['accumulated_depreciation']) : '-' }}</td>
                            <td class="fw-semibold">{{ number_format($dep['book_value']) }}</td>
                            <td>
                                <span class="badge {{ $statusClasses[$dep['status']] ?? 'bg-secondary' }}">
                                    {{ $dep['status_label'] }}
                                </span>
                                @if($dep['useful_life_years'] !== null && $dep['purchase_price'] > 0)
                                    <div class="progress mt-2" style="height:6px;">
                                        <div class="progress-bar bg-info" role="progressbar"
                                             style="width: {{ $dep['depreciation_percentage'] }}%;"
                                             aria-valuenow="{{ $dep['depreciation_percentage'] }}"
                                             aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                    <div class="small text-muted mt-1">
                                        {{ $dep['depreciation_percentage'] }}%
                                        @if($dep['remaining_months'] > 0)
                                            — {{ $dep['remaining_months'] }} ماه باقی‌مانده
                                        @endif
                                    </div>
                                @endif
                                <div class="mt-1">
                                    <a href="{{ route('assets.financial.edit', $asset) }}" class="small">ویرایش اطلاعات مالی</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center text-muted py-5">موردی مطابق فیلتر پیدا نشد.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if(method_exists($rows, 'hasPages') && $rows->hasPages())
            <div class="card-footer bg-white">
                {{ $rows->links() }}
            </div>
        @endif
    </div>

</div>

@endsection
