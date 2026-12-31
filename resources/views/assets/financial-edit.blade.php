@extends('layouts.app')

@section('title', 'اطلاعات مالی دارایی')

@section('content')

<div class="container py-2" style="max-width: 960px;">

    <x-page-header
        eyebrow="کنترل مالی"
        title="اطلاعات مالی و سند تحصیل"
        :subtitle="$asset->title.' ـ '.($asset->asset_code ?: $asset->inventory_code)"
    >
        <x-slot:actions>
            <a href="{{ route('assets.financial.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                بازگشت به کنترل مالی
            </a>
            <a href="{{ route('assets.show', $asset) }}" class="btn btn-outline-secondary">
                پرونده دارایی
            </a>
        </x-slot:actions>
    </x-page-header>

    @include('partials.alerts')

    <div class="asset-note mb-3">
        <i class="bi bi-shield-check" aria-hidden="true"></i>
        <div>
            این بخش مستقل از اطلاعات فنی دارایی است. هر تغییر با مقدار قبل و بعد، کاربر، زمان و نشانی ورود در سابقه حسابرسی ثبت می‌شود.
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>
                <i class="bi bi-graph-down-arrow" aria-hidden="true"></i>
                خلاصه استهلاک (خط مستقیم)
            </span>
            <span class="badge bg-secondary">{{ $depreciation['status_label'] }}</span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">تاریخ شروع استهلاک</div><div class="asset-fact-value">{{ $depreciation['start_date'] ? \App\Support\JalaliDate::date($depreciation['start_date']) : '-' }}</div></div></div>
                <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">عمر مفید</div><div class="asset-fact-value">{{ $depreciation['useful_life_years'] ? $depreciation['useful_life_years'].' سال' : '-' }}</div></div></div>
                <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">استهلاک سالانه (ریال)</div><div class="asset-fact-value">{{ number_format($depreciation['annual_depreciation']) }}</div></div></div>
                <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">استهلاک انباشته تا امروز (ریال)</div><div class="asset-fact-value">{{ number_format($depreciation['accumulated_depreciation']) }}</div></div></div>
                <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">ارزش دفتری (ریال)</div><div class="asset-fact-value">{{ number_format($depreciation['book_value']) }}</div></div></div>
                <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">ارزش اسقاط (ریال)</div><div class="asset-fact-value">{{ number_format($depreciation['salvage_value']) }}</div></div></div>
                <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">ماه‌های گذشته</div><div class="asset-fact-value">{{ $depreciation['elapsed_months'] }}</div></div></div>
                <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">ماه‌های باقی‌مانده</div><div class="asset-fact-value">{{ $depreciation['remaining_months'] }}</div></div></div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('assets.financial.update', $asset) }}" class="card">

        @csrf
        @method('PATCH')

        <div class="card-header">
            <i class="bi bi-receipt" aria-hidden="true"></i>
            مشخصات تحصیل
        </div>

        <div class="card-body">
            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">تاریخ خرید/تحصیل</label>
                    <input type="text" name="purchase_date" class="form-control jalali-date-input" dir="ltr" data-jdp
                           placeholder="1405/05/16"
                           value="{{ old('purchase_date', $asset->purchase_date ? \App\Support\JalaliDate::input($asset->purchase_date) : '') }}">
                </div>

                <div class="col-md-6">
                    <label class="form-label">بهای تحصیل (ریال)</label>
                    <input type="number" step="0.01" min="0" name="purchase_price" class="form-control"
                           value="{{ old('purchase_price', $asset->purchase_price ?? 0) }}" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">تأمین‌کننده / طرف معامله</label>
                    <input type="text" name="supplier_name" class="form-control" maxlength="255"
                           value="{{ old('supplier_name', $asset->supplier_name) }}">
                </div>

                <div class="col-md-6">
                    <label class="form-label">شماره فاکتور، صورت‌جلسه یا سند تحصیل</label>
                    <input type="text" name="acquisition_document_number" class="form-control" maxlength="150"
                           value="{{ old('acquisition_document_number', $asset->acquisition_document_number) }}">
                    <div class="form-text">برای مبالغ بیشتر از صفر الزامی است.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">عمر مفید (سال)</label>
                    <input type="number" min="1" max="100" step="1" name="useful_life_years" class="form-control" dir="ltr"
                           value="{{ old('useful_life_years', $asset->getRawOriginal('useful_life_years')) }}">
                    <div class="form-text">عدد صحیح بین ۱ تا ۱۰۰ سال.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">ارزش اسقاط (ریال)</label>
                    <input type="number" step="0.01" min="0" name="salvage_value" class="form-control" dir="ltr"
                           value="{{ old('salvage_value', (float) ($asset->getRawOriginal('salvage_value') ?? 0)) }}">
                    <div class="form-text">ارزش باقی‌مانده در پایان عمر مفید؛ نمی‌تواند از بهای تحصیل بیشتر باشد.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">تاریخ شروع استهلاک (شمسی)</label>
                    <input type="text" name="depreciation_start_date" class="form-control jalali-date-input" dir="ltr" data-jdp
                           placeholder="{{ $depreciation['start_date'] ? \App\Support\JalaliDate::input($depreciation['start_date']) : '1405/05/16' }}"
                           value="{{ old('depreciation_start_date', $asset->getRawOriginal('depreciation_start_date') ? \App\Support\JalaliDate::input($asset->getRawOriginal('depreciation_start_date')) : '') }}">
                    <div class="form-text">
                        اختیاری. اگر خالی باشد، تاریخ اولین تحویل به شخص مبنای استهلاک است.
                        @if($depreciation['start_date'])
                            (مبنای فعلی: {{ \App\Support\JalaliDate::date($depreciation['start_date']) }} — {{ $depreciation['start_source'] === 'manual' ? 'دستی' : 'اولین تحویل' }})
                        @else
                            (هنوز تحویل به شخص ثبت نشده است.)
                        @endif
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label">علت اصلاح اطلاعات مالی</label>
                    <textarea name="change_reason" class="form-control" rows="3" maxlength="1000" required
                              placeholder="علت اصلاح، شماره درخواست یا مستند مربوط را وارد کنید.">{{ old('change_reason') }}</textarea>
                    <div class="form-text">این علت همراه با مقادیر قبل و بعد در سابقه حسابرسی ثبت می‌شود.</div>
                </div>

            </div>
        </div>

        <div class="card-footer d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <div class="text-muted small">هر تغییر قابل ردیابی است.</div>

            <div class="d-flex gap-2">
                <a href="{{ route('assets.financial.index') }}" class="btn btn-outline-secondary">انصراف</a>
                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check2" aria-hidden="true"></i>
                    ثبت کنترل‌شده اطلاعات مالی
                </button>
            </div>
        </div>

    </form>

</div>

@endsection

@include('partials.jalali-datepicker')
