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
