@extends('layouts.app')

@section('title', 'گزارش استهلاک اموال')

@section('content')

@php
    $filters = $filters ?? [];
    $palette = ['#3155d9', '#10958b', '#8b5cf6', '#d78a17', '#db5176', '#1688ae', '#64748b'];
    $maxShare = max(1, collect($groups)->max('share') ?? 1);
@endphp

<div class="container-fluid py-2">

    <x-page-header
        eyebrow="مرکز گزارش‌ها"
        title="گزارش استهلاک اموال"
        subtitle="گزارش استهلاک خط مستقیم به تفکیک پرسنل، واحد سازمانی/بخش، سایت/ساختمان و موقعیت مکانی"
    >
        <x-slot:actions>
            <a href="{{ route('assets.depreciation.export', request()->query()) }}" class="btn btn-outline-success">
                <i class="bi bi-file-earmark-excel" aria-hidden="true"></i>
                خروجی Excel
            </a>
            <a href="{{ route('reports.depreciation.print', request()->query()) }}" target="_blank" class="btn btn-outline-secondary">
                <i class="bi bi-printer" aria-hidden="true"></i>
                چاپ / ذخیره PDF
            </a>
            <a href="{{ route('assets.depreciation.index', request()->query()) }}" class="btn btn-outline-primary">
                <i class="bi bi-calculator" aria-hidden="true"></i>
                صفحه استهلاک
            </a>
        </x-slot:actions>
    </x-page-header>

    @include('reports.partials.tabs', ['active' => 'depreciation', 'canViewFinancial' => $canViewFinancial])

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('reports.depreciation') }}" class="row g-3 align-items-end">
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="reportDepSearch">جستجو</label>
                    <input type="text" id="reportDepSearch" name="q" class="form-control"
                           value="{{ $search }}" placeholder="عنوان، کد اموال، کد انبار یا سریال">
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="reportDepStatus">وضعیت استهلاک</label>
                    <select id="reportDepStatus" name="status" class="form-select">
                        <option value="all" @selected($status === 'all')>همه</option>
                        <option value="active" @selected($status === 'active')>در حال استهلاک</option>
                        <option value="fully_depreciated" @selected($status === 'fully_depreciated')>کاملاً مستهلک</option>
                        <option value="without" @selected($status === 'without')>بدون محاسبه یا هنوز تحویل نشده</option>
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="reportDepEmployee">پرسنل (تحویل‌گیرنده)</label>
                    <select id="reportDepEmployee" name="employee_id" class="form-select">
                        <option value="">همه پرسنل</option>
                        @foreach($employees as $employee)
                            <option value="{{ $employee->id }}" @selected((int) ($filters['employee_id'] ?? 0) === (int) $employee->id)>
                                {{ $employee->display_name }}@if($employee->personnel_code) · {{ $employee->personnel_code }}@endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="reportDepDepartment">واحد سازمانی / بخش</label>
                    <select id="reportDepDepartment" name="department_id" class="form-select">
                        <option value="">همه واحدها</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}" @selected((int) ($filters['department_id'] ?? 0) === (int) $department->id)>
                                {{ $department->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="reportDepSite">سایت / ساختمان</label>
                    <select id="reportDepSite" name="site_id" class="form-select">
                        <option value="">همه سایت‌ها و ساختمان‌ها</option>
                        @foreach($sites as $site)
                            <option value="{{ $site->id }}" @selected((int) ($filters['site_id'] ?? 0) === (int) $site->id)>
                                {{ $site->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="reportDepLocation">موقعیت مکانی</label>
                    <select id="reportDepLocation" name="location_id" class="form-select">
                        <option value="">همه موقعیت‌ها</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}" @selected((int) ($filters['location_id'] ?? 0) === (int) $location->id)>
                                {{ $location->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="reportDepCategory">دسته‌بندی</label>
                    <select id="reportDepCategory" name="category_id" class="form-select">
                        <option value="">همه دسته‌ها</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected((int) ($filters['category_id'] ?? 0) === (int) $category->id)>
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @if($currentUser->isSuperAdmin())
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label" for="reportDepCompany">شرکت</label>
                        <select id="reportDepCompany" name="company_id" class="form-select">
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
                    <label class="form-label" for="reportDepAsOf">محاسبه تا تاریخ (شمسی)</label>
                    <input type="text" id="reportDepAsOf" name="as_of" class="form-control jalali-date-input"
                           dir="ltr" data-jdp autocomplete="off" placeholder="1405/10/11" value="{{ request('as_of') }}">
                </div>
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="reportDepGroup">گروه‌بندی گزارش</label>
                    <select id="reportDepGroup" name="group" class="form-select">
                        @foreach($groupsCatalog as $value => $label)
                            <option value="{{ $value }}" @selected($group === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-6 col-md-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">اعمال فیلتر</button>
                    <a href="{{ route('reports.depreciation') }}" class="btn btn-outline-secondary">پاک کردن</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach([
            ['تعداد دارایی', number_format($summary['all']), ''],
            ['بهای تحصیل (ریال)', number_format($summary['purchase_value']), ''],
            ['استهلاک انباشته (ریال)', number_format($summary['accumulated_depreciation']), 'text-danger'],
            ['ارزش دفتری (ریال)', number_format($summary['book_value']), 'text-success'],
        ] as [$label, $value, $class])
            <div class="col-xl-3 col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="text-muted small">{{ $label }}</div>
                        <div class="fs-4 fw-bold {{ $class }}">{{ $value }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3"><strong>ترکیب وضعیت استهلاک</strong></div>
                <div class="card-body">
                    @php
                        $statusBuckets = [
                            ['در حال استهلاک', $summary['active'], '#3155d9'],
                            ['کاملاً مستهلک', $summary['fully_depreciated'], '#10958b'],
                            ['بدون محاسبه / تحویل‌نشده', $summary['without'], '#d78a17'],
                        ];
                        $statusTotal = max(1, $summary['all']);
                    @endphp
                    @foreach($statusBuckets as [$label, $count, $color])
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small mb-1">
                                <span>{{ $label }}</span>
                                <strong>{{ number_format($count) }}</strong>
                            </div>
                            <div class="progress" style="height:10px;">
                                <div class="progress-bar" style="width: {{ round(100 * $count / $statusTotal, 1) }}%; background: {{ $color }};"></div>
                            </div>
                        </div>
                    @endforeach
                    <div class="small text-muted mt-3">
                        استهلاک سالانه: {{ number_format($summary['annual_depreciation']) }} ریال
                        — ماهانه: {{ number_format($summary['monthly_depreciation']) }} ریال
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <strong>جمع‌بندی بر اساس: {{ $groupsCatalog[$group] ?? '' }}</strong>
                    <form method="GET" class="d-flex gap-2 align-items-center">
                        @foreach(request()->except(['group', 'page']) as $key => $value)
                            @if(is_scalar($value) && $value !== '')
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <select name="group" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="تغییر گروه‌بندی">
                            @foreach($groupsCatalog as $value => $label)
                                <option value="{{ $value }}" @selected($group === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                <div class="card-body" style="max-height: 380px; overflow: auto;">
                    @forelse($groups as $i => $bucket)
                        <div class="mb-3">
                            <div class="d-flex justify-content-between gap-3 mb-1">
                                <a href="{{ route('reports.depreciation', array_merge(request()->except('page'), [match($group) {
                                    'site' => 'site_id',
                                    'location' => 'location_id',
                                    'employee' => 'employee_id',
                                    'department' => 'department_id',
                                    default => 'status',
                                } => $bucket['key']])) }}"
                                   class="text-decoration-none">
                                    {{ $bucket['label'] }}
                                </a>
                                <strong class="text-nowrap small">
                                    {{ number_format($bucket['book_value']) }} ریال
                                    <span class="text-muted fw-normal">({{ number_format($bucket['share'], 1) }}٪)</span>
                                </strong>
                            </div>
                            <div class="progress" style="height:10px; border-radius: 8px;">
                                <div class="progress-bar" style="width: {{ max(0, min(100, 100 * $bucket['share'] / $maxShare)) }}%; background: {{ $palette[$i % count($palette)] }};"></div>
                            </div>
                            <div class="small text-muted mt-1">
                                {{ number_format($bucket['count']) }} دارایی —
                                بهای تحصیل {{ number_format($bucket['purchase_value']) }} ریال —
                                استهلاک انباشته {{ number_format($bucket['accumulated_depreciation']) }} ریال
                            </div>
                        </div>
                    @empty
                        <p class="text-muted text-center py-4">داده‌ای با این فیلترها پیدا نشد.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <strong>جزئیات استهلاک دارایی‌ها</strong>
            <span class="small text-muted">{{ number_format($summary['all']) }} رکورد</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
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
                    @forelse($rows as $row)
                        @php
                            $asset = $row['asset'];
                            $dep = $row['depreciation'];
                        @endphp
                        <tr>
                            <td dir="ltr">{{ $asset->asset_code ?: '-' }}</td>
                            <td><strong>{{ $asset->title }}</strong></td>
                            <td>{{ $asset->custodyEmployee?->display_name ?? '-' }}</td>
                            <td>{{ $asset->custodyDepartment?->name ?? '-' }}</td>
                            <td>{{ $asset->currentSite?->name ?? '-' }}</td>
                            <td>{{ $asset->currentLocation?->name ?? '-' }}</td>
                            <td>{{ number_format($dep['purchase_price']) }}</td>
                            <td>{{ $dep['useful_life_years'] ?? '-' }} سال</td>
                            <td>{{ $dep['start_date'] ? \App\Support\JalaliDate::date($dep['start_date']) : '-' }}</td>
                            <td>{{ number_format($dep['annual_depreciation']) }}</td>
                            <td class="text-danger">{{ number_format($dep['accumulated_depreciation']) }}</td>
                            <td class="fw-semibold text-success">{{ number_format($dep['book_value']) }}</td>
                            <td><span class="badge bg-light text-dark border">{{ $dep['status_label'] }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="13" class="text-center text-muted py-4">دارایی مطابق فیلتر پیدا نشد.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">
                {{ $rows->links() }}
            </div>
        </div>
    </div>

</div>

@endsection

@include('partials.jalali-datepicker')
