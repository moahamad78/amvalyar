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
    $filters = $filters ?? [];
@endphp

<div class="container-fluid py-2">

    <x-page-header
        eyebrow="کنترل مالی"
        title="استهلاک اموال"
        subtitle="محاسبه استهلاک خط مستقیم بر اساس عمر مفید و تاریخ تحویل دارایی به شخص، با تفکیک پرسنل، واحد/بخش، سایت/ساختمان و موقعیت مکانی"
    >
        <x-slot:actions>
            <a href="{{ route('reports.depreciation', request()->query()) }}" class="btn btn-outline-primary">
                <i class="bi bi-bar-chart-line" aria-hidden="true"></i>
                گزارش استهلاک
            </a>
            <a href="{{ route('assets.depreciation.export', request()->query()) }}" class="btn btn-outline-success">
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
            @if($asOf ?? null)
                <span class="d-block mt-1">محاسبه بر مبنای تاریخ: <strong>{{ \App\Support\JalaliDate::date($asOf) }}</strong></span>
            @endif
        </div>
    </div>

    {{-- فیلترها --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">
            <i class="bi bi-funnel" aria-hidden="true"></i>
            فیلتر استهلاک بر اساس پرسنل، بخش، ساختمان و وضعیت
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="depreciationSearch">جستجو</label>
                    <input type="text" id="depreciationSearch" name="q" class="form-control"
                           value="{{ $search }}" placeholder="عنوان، کد اموال، کد انبار یا سریال">
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="depreciationStatus">وضعیت استهلاک</label>
                    <select id="depreciationStatus" name="status" class="form-select">
                        <option value="all" @selected($status === 'all')>همه</option>
                        <option value="active" @selected($status === 'active')>در حال استهلاک</option>
                        <option value="fully_depreciated" @selected($status === 'fully_depreciated')>کاملاً مستهلک</option>
                        <option value="without" @selected($status === 'without')>بدون محاسبه یا هنوز تحویل نشده</option>
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="depreciationEmployee">پرسنل (تحویل‌گیرنده)</label>
                    <select id="depreciationEmployee" name="employee_id" class="form-select">
                        <option value="">همه پرسنل</option>
                        @foreach($employees as $employee)
                            <option value="{{ $employee->id }}" @selected((int) ($filters['employee_id'] ?? 0) === (int) $employee->id)>
                                {{ $employee->display_name }}@if($employee->personnel_code) · {{ $employee->personnel_code }}@endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="depreciationDepartment">واحد سازمانی / بخش</label>
                    <select id="depreciationDepartment" name="department_id" class="form-select">
                        <option value="">همه واحدها</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}" @selected((int) ($filters['department_id'] ?? 0) === (int) $department->id)>
                                {{ $department->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="depreciationSite">سایت / ساختمان</label>
                    <select id="depreciationSite" name="site_id" class="form-select">
                        <option value="">همه سایت‌ها و ساختمان‌ها</option>
                        @foreach($sites as $site)
                            <option value="{{ $site->id }}" @selected((int) ($filters['site_id'] ?? 0) === (int) $site->id)>
                                {{ $site->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="depreciationLocation">موقعیت مکانی</label>
                    <select id="depreciationLocation" name="location_id" class="form-select">
                        <option value="">همه موقعیت‌ها</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}" @selected((int) ($filters['location_id'] ?? 0) === (int) $location->id)>
                                {{ $location->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="depreciationCategory">دسته‌بندی</label>
                    <select id="depreciationCategory" name="category_id" class="form-select">
                        <option value="">همه دسته‌ها</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected((int) ($filters['category_id'] ?? 0) === (int) $category->id)>
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @if(auth()->user()->isSuperAdmin())
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label" for="depreciationCompany">شرکت</label>
                        <select id="depreciationCompany" name="company_id" class="form-select">
                            <option value="">همه شرکت‌ها</option>
                            @foreach($companies as $company)
                                <option value="{{ $company->id }}" @selected((int) ($filters['company_id'] ?? 0) === (int) $company->id)>
                                    {{ $company->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="depreciationAsOf">محاسبه تا تاریخ (شمسی)</label>
                    <input type="text" id="depreciationAsOf" name="as_of" class="form-control jalali-date-input"
                           dir="ltr" data-jdp autocomplete="off" placeholder="1405/10/11"
                           value="{{ request('as_of') }}">
                </div>
                <div class="col-xl-3 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">اعمال فیلتر</button>
                    <a href="{{ route('assets.depreciation.index') }}" class="btn btn-outline-secondary">پاک کردن</a>
                </div>
            </form>
        </div>
    </div>

    {{-- کارت‌های خلاصه --}}
    <div class="row g-3 mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">دارایی‌های مطابق فیلتر</div>
                    <div class="fs-3 fw-bold">{{ number_format($summary['all']) }}</div>
                    <div class="small text-muted mt-1">
                        در حال استهلاک: {{ number_format($summary['active']) }}
                        — کاملاً مستهلک: {{ number_format($summary['fully_depreciated']) }}
                        — بدون محاسبه: {{ number_format($summary['without']) }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">بهای تحصیل کل (ریال)</div>
                    <div class="fs-4 fw-bold">{{ number_format($summary['purchase_value']) }}</div>
                    <div class="small text-muted mt-1">ارزش اسقاط: {{ number_format($summary['salvage_value']) }}</div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">استهلاک انباشته (ریال)</div>
                    <div class="fs-4 fw-bold text-danger">{{ number_format($summary['accumulated_depreciation']) }}</div>
                    <div class="small text-muted mt-1">
                        سالانه: {{ number_format($summary['annual_depreciation']) }}
                        — ماهانه: {{ number_format($summary['monthly_depreciation']) }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">ارزش دفتری کل (ریال)</div>
                    <div class="fs-4 fw-bold text-success">{{ number_format($summary['book_value']) }}</div>
                </div>
            </div>
        </div>
    </div>

    {{-- خلاصه گروه‌بندی‌شده --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <strong>
                <i class="bi bi-diagram-3" aria-hidden="true"></i>
                جمع‌بندی استهلاک به تفکیک
            </strong>
            <form method="GET" class="d-flex gap-2 align-items-center">
                @foreach(request()->except(['group', 'page']) as $key => $value)
                    @if(is_scalar($value) && $value !== '')
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <label class="small text-muted" for="depreciationGroup">نمایش بر اساس</label>
                <select id="depreciationGroup" name="group" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach($groupsCatalog as $value => $label)
                        <option value="{{ $value }}" @selected($group === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-sm btn-primary">نمایش</button></noscript>
            </form>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>{{ $groupsCatalog[$group] ?? 'گروه' }}</th>
                        <th>تعداد دارایی</th>
                        <th>در حال استهلاک</th>
                        <th>کاملاً مستهلک</th>
                        <th>بهای تحصیل (ریال)</th>
                        <th>استهلاک انباشته (ریال)</th>
                        <th>ارزش دفتری (ریال)</th>
                        <th style="min-width:120px;">سهم از بهای تحصیل</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($groups as $bucket)
                        <tr>
                            <td class="fw-semibold">{{ $bucket['label'] }}</td>
                            <td>{{ number_format($bucket['count']) }}</td>
                            <td>{{ number_format($bucket['active']) }}</td>
                            <td>{{ number_format($bucket['fully_depreciated']) }}</td>
                            <td>{{ number_format($bucket['purchase_value']) }}</td>
                            <td class="text-danger">{{ number_format($bucket['accumulated_depreciation']) }}</td>
                            <td class="text-success fw-semibold">{{ number_format($bucket['book_value']) }}</td>
                            <td>
                                <div class="progress" style="height:8px;">
                                    <div class="progress-bar" style="width: {{ min(100, $bucket['share']) }}%;"></div>
                                </div>
                                <div class="small text-muted mt-1">{{ number_format($bucket['share'], 1) }}٪</div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">داده‌ای برای جمع‌بندی وجود ندارد.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- جدول اصلی --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <strong>فهرست استهلاک دارایی‌ها</strong>
            <span class="small text-muted">{{ number_format($summary['all']) }} دارایی</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>کد اموال</th>
                        <th>عنوان</th>
                        <th>پرسنل / واحد / سایت</th>
                        <th>تاریخ تحصیل</th>
                        <th>بهای تحصیل (ریال)</th>
                        <th>عمر مفید</th>
                        <th>شروع استهلاک</th>
                        <th>استهلاک سالانه</th>
                        <th>استهلاک انباشته</th>
                        <th>ارزش دفتری</th>
                        <th style="min-width:190px;">وضعیت</th>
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
                            <td>
                                <strong>{{ $asset->title }}</strong>
                                @if($asset->category)
                                    <div class="small text-muted">{{ $asset->category->name }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="small">
                                    <i class="bi bi-person" aria-hidden="true"></i>
                                    {{ $asset->custodyEmployee?->display_name ?? 'بدون پرسنل' }}
                                </div>
                                <div class="small text-muted">
                                    <i class="bi bi-diagram-2" aria-hidden="true"></i>
                                    {{ $asset->custodyDepartment?->name ?? 'بدون واحد' }}
                                </div>
                                <div class="small text-muted">
                                    <i class="bi bi-building" aria-hidden="true"></i>
                                    {{ $asset->currentSite?->name ?? 'بدون سایت' }}
                                    @if($asset->currentLocation)
                                        / {{ $asset->currentLocation->name }}
                                    @endif
                                </div>
                            </td>
                            <td>{{ \App\Support\JalaliDate::date($asset->getRawOriginal('purchase_date')) }}</td>
                            <td>{{ $dep['purchase_price'] > 0 ? number_format($dep['purchase_price']) : '-' }}</td>
                            <td>{{ $dep['useful_life_years'] ?? '-' }} سال</td>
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

@include('partials.jalali-datepicker')
