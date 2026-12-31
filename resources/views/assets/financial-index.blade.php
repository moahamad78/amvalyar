@extends('layouts.app')

@section('title', 'کنترل مالی اموال')

@section('content')

@php
    $result = $importResult ?? null;
@endphp

<div class="container py-2">

    <x-page-header
        eyebrow="کنترل مالی"
        title="کنترل مالی اموال"
        subtitle="تکمیل تاریخ تحصیل، بهای تحصیل، تأمین‌کننده و شماره سند به‌صورت تکی یا گروهی با فایل اکسل"
    >
        <x-slot:actions>
            <a href="{{ route('assets.depreciation.index') }}" class="btn btn-outline-primary">
                <i class="bi bi-graph-down-arrow" aria-hidden="true"></i>
                بخش استهلاک
            </a>
            <a href="{{ route('assets.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                بازگشت به اموال
            </a>
        </x-slot:actions>
    </x-page-header>

    @include('partials.alerts')

    <div class="asset-note mb-4">
        <i class="bi bi-shield-check" aria-hidden="true"></i>
        <div>
            این بخش از پرونده دارایی جداست. دارایی‌ها را ابتدا انباردار تعریف می‌کند و اینجا اطلاعات مالی آن‌ها تکمیل می‌شود.
            هر تغییر با مقدار قبل و بعد، کاربر و زمان در سابقه حسابرسی ثبت می‌شود.
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted">کل دارایی‌ها</div>
                    <div class="fs-3 fw-bold">{{ number_format($summary['all']) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted">اطلاعات مالی ناقص</div>
                    <div class="fs-3 fw-bold text-danger">{{ number_format($summary['incomplete']) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted">اطلاعات مالی کامل</div>
                    <div class="fs-3 fw-bold text-success">{{ number_format($summary['complete']) }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <span>
                <i class="bi bi-file-earmark-excel" aria-hidden="true"></i>
                تکمیل گروهی با فایل Excel
            </span>
            <a href="{{ route('assets.financial.template') }}" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-download" aria-hidden="true"></i>
                دانلود قالب Excel
            </a>
        </div>
        <div class="card-body">
            <p class="text-muted small mb-3">
                ملاک تطبیق هر ردیف با دارایی، «کد اموال» یا «کد انبار» است. اگر هر دو را بنویسید باید به یک دارایی اشاره کنند.
                فقط سلول‌هایی را پر کنید که می‌خواهید تکمیل یا اصلاح شوند؛ سلول خالی مقدار قبلی را تغییر نمی‌دهد.
                ستون‌های اضافی قالب: عمر مفید (سال)، ارزش اسقاط (ریال) و تاریخ شروع استهلاک.
            </p>

            <form method="POST" action="{{ route('assets.financial.import') }}" enctype="multipart/form-data" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-5">
                    <label class="form-label" for="financialImportFile">فایل Excel تکمیل‌شده</label>
                    <input type="file" id="financialImportFile" name="file" class="form-control" accept=".xlsx" required>
                    <div class="form-text">حداکثر ۱۰۰۰ ردیف و ۱۰ مگابایت. اگر یک ردیف خطا داشته باشد، هیچ ردیفی ذخیره نمی‌شود.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="financialChangeReason">علت تکمیل یا اصلاح</label>
                    <input type="text" id="financialChangeReason" name="change_reason" class="form-control" maxlength="1000" required
                           value="{{ old('change_reason') }}" placeholder="مثلاً تکمیل اطلاعات مالی طبق اسناد خرید">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-upload" aria-hidden="true"></i>
                        بارگذاری و اعمال
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if($result)
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <span>نتیجه بارگذاری فایل</span>
                <div class="d-flex gap-1 flex-wrap">
                    <span class="badge bg-secondary">کل: {{ $result['total_rows'] }}</span>
                    <span class="badge bg-success">سالم: {{ $result['valid_rows'] }}</span>
                    <span class="badge bg-danger">خطادار: {{ $result['error_rows'] }}</span>
                    <span class="badge bg-primary">تغییر: {{ $result['changed_rows'] }}</span>
                </div>
            </div>
            <div class="card-body">
                @if($result['applied'])
                    <div class="alert alert-success mb-3">
                        @if($result['changed_rows'] > 0)
                            اطلاعات مالی {{ number_format($result['changed_rows']) }} دارایی با موفقیت تکمیل شد.
                        @else
                            هیچ تغییری لازم نبود؛ همه مقادیر فایل با اطلاعات فعلی یکسان بودند.
                        @endif
                        @if($result['unchanged_rows'] > 0 && $result['changed_rows'] > 0)
                            {{ number_format($result['unchanged_rows']) }} ردیف بدون تغییر بود.
                        @endif
                    </div>
                @else
                    <div class="alert alert-danger mb-3">
                        فایل خطا دارد. هیچ ردیفی ذخیره نشد. خطاها را رفع کنید و فایل را دوباره بارگذاری کنید.
                    </div>
                @endif

                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th>ردیف Excel</th>
                            <th>کد اموال</th>
                            <th>کد انبار</th>
                            <th>عنوان</th>
                            <th>نتیجه</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($result['rows'] as $row)
                            <tr class="{{ $row['valid'] ? '' : 'table-danger' }}">
                                <td>{{ $row['excel_row'] }}</td>
                                <td dir="ltr">{{ $row['asset_code'] !== '' ? $row['asset_code'] : '-' }}</td>
                                <td dir="ltr">{{ $row['inventory_code'] !== '' ? $row['inventory_code'] : '-' }}</td>
                                <td>{{ $row['title'] }}</td>
                                <td>
                                    @if($row['valid'])
                                        @if($row['changes'] === [])
                                            <span class="badge bg-secondary">بدون تغییر</span>
                                        @else
                                            <span class="badge bg-success">تکمیل می‌شود</span>
                                            <span class="small text-muted">{{ implode('، ', $row['changes']) }}</span>
                                        @endif
                                    @else
                                        <ul class="small text-danger mb-0 ps-3">
                                            @foreach($row['errors'] as $error)
                                                <li>{{ $error }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label" for="financialSearch">جستجو</label>
                    <input type="text" id="financialSearch" name="q" class="form-control"
                           value="{{ $search }}" placeholder="عنوان، کد اموال، کد انبار یا شماره سریال">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="financialStatus">وضعیت اطلاعات مالی</label>
                    <select id="financialStatus" name="status" class="form-select">
                        <option value="incomplete" @selected($status === 'incomplete')>فقط ناقص‌ها</option>
                        <option value="complete" @selected($status === 'complete')>فقط کامل‌ها</option>
                        <option value="all" @selected($status === 'all')>همه</option>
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
                        <th>تأمین‌کننده</th>
                        <th>شماره سند</th>
                        <th style="min-width:170px;">وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($rows as $row)
                        @php
                            $asset = $row['asset'];
                            $rawPrice = (float) ($asset->getRawOriginal('purchase_price') ?? 0);
                        @endphp
                        <tr>
                            <td dir="ltr">{{ $asset->getRawOriginal('asset_code') ?: '-' }}</td>
                            <td dir="ltr">{{ $asset->getRawOriginal('inventory_code') ?: '-' }}</td>
                            <td>{{ $asset->title }}</td>
                            <td>{{ \App\Support\JalaliDate::date($asset->getRawOriginal('purchase_date')) }}</td>
                            <td>{{ $rawPrice > 0 ? number_format($rawPrice) : '-' }}</td>
                            <td>{{ $asset->getRawOriginal('useful_life_years') ?: '-' }}</td>
                            <td>{{ $asset->getRawOriginal('supplier_name') ?: '-' }}</td>
                            <td>{{ $asset->getRawOriginal('acquisition_document_number') ?: '-' }}</td>
                            <td>
                                @if($row['complete'])
                                    <span class="badge bg-success">کامل</span>
                                @else
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach($row['missing'] as $missing)
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">{{ $missing }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('assets.financial.edit', $asset) }}" class="btn btn-sm btn-primary">
                                    {{ $row['complete'] ? 'ویرایش' : 'تکمیل' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-muted py-5">موردی مطابق فیلتر پیدا نشد.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($rows->hasPages())
            <div class="card-footer bg-white">
                {{ $rows->links() }}
            </div>
        @endif
    </div>

</div>

@endsection
