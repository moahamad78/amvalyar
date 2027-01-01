@extends('layouts.app')

@section('title','ثبت دارایی')

@section('content')

<div class="container py-3">

    <x-page-header
        eyebrow="اموال"
        title="ثبت دارایی جدید"
        subtitle="ثبت پروندهٔ دارایی در انبار سایت انتخاب‌شده"
    >
        <x-slot:actions>
            <a href="{{ route('assets.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                بازگشت
            </a>
        </x-slot:actions>
    </x-page-header>

    @include('partials.alerts')

    @if($sites->isEmpty())
        <div class="asset-note mb-3" role="alert">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <div>
                برای ثبت دارایی در انبار به هیچ سایت فعالی دسترسی «دریافت» ندارید.
                از مدیر سیستم بخواهید دسترسی انبار سایت مناسب را برای شما فعال کند.
            </div>
        </div>
    @endif

    <div class="asset-create-layout">

        <div class="asset-create-main">

            <form
                id="asset-create-form"
                enctype="multipart/form-data"
                action="{{ route('assets.store') }}"
                method="POST"
                autocomplete="off"
            >

                @csrf

                @php($asset = null)

                @include('assets.form')

                <div class="card mt-3 asset-submit-bar">
                    <div class="card-body d-flex justify-content-between align-items-center gap-2 flex-wrap">
                        <div class="text-muted small">
                            <i class="bi bi-info-circle" aria-hidden="true"></i>
                            کد دائمی دارایی پس از تأیید پرونده صادر می‌شود.
                        </div>

                        <div class="d-flex gap-2">
                            <a href="{{ route('assets.index') }}" class="btn btn-outline-secondary">انصراف</a>
                            <button type="submit" class="btn btn-primary" @disabled($sites->isEmpty())>
                                <i class="bi bi-check2" aria-hidden="true"></i>
                                ثبت دارایی
                            </button>
                        </div>
                    </div>
                </div>

            </form>

        </div>

        <aside class="asset-create-aside" aria-label="پیش‌نمایش پرونده">

            <div class="asset-create-aside-inner">

                <section class="asset-form-section asset-summary-card">

                    <h2>
                        <i class="bi bi-clipboard2-data" aria-hidden="true"></i>
                        پیش‌نمایش پرونده
                    </h2>

                    <p>این خلاصه با تکمیل فرم به‌روز می‌شود.</p>

                    <div class="asset-progress">
                        <div class="asset-progress-head">
                            <span>آمادگی ثبت</span>
                            <strong id="asset-progress-percent">۰٪</strong>
                        </div>
                        <div
                            class="asset-progress-track"
                            role="progressbar"
                            aria-label="آمادگی ثبت پرونده"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-valuenow="0"
                            id="asset-progress-bar"
                        >
                            <span></span>
                        </div>
                    </div>

                    <ul class="asset-checklist">
                        <li data-step="site">
                            <i class="bi bi-circle" aria-hidden="true"></i>
                            انبار سایت انتخاب شده
                        </li>
                        <li data-step="base">
                            <i class="bi bi-circle" aria-hidden="true"></i>
                            عنوان، دسته‌بندی و نوع دارایی
                        </li>
                        <li data-step="technical">
                            <i class="bi bi-circle" aria-hidden="true"></i>
                            دست‌کم یک مشخصه فنی
                        </li>
                        <li data-step="photos">
                            <i class="bi bi-circle" aria-hidden="true"></i>
                            افزودن تصویر (اختیاری)
                        </li>
                    </ul>

                    <dl class="asset-summary-list">
                        <div>
                            <dt>انبار سایت</dt>
                            <dd id="asset-summary-site">—</dd>
                        </div>
                        <div>
                            <dt>عنوان دارایی</dt>
                            <dd id="asset-summary-title">—</dd>
                        </div>
                        <div>
                            <dt>دسته‌بندی</dt>
                            <dd id="asset-summary-category">—</dd>
                        </div>
                        <div>
                            <dt>نوع دارایی</dt>
                            <dd id="asset-summary-type">—</dd>
                        </div>
                        <div>
                            <dt>کد انبار</dt>
                            <dd id="asset-summary-inventory">—</dd>
                        </div>
                        <div>
                            <dt>تصاویر</dt>
                            <dd id="asset-summary-photos">۰ تصویر</dd>
                        </div>
                    </dl>

                    <div class="asset-summary-note">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        <span>کد دائمی دارایی پس از تکمیل پرونده و تأیید جمعدار اموال صادر می‌شود.</span>
                    </div>

                    <button
                        type="submit"
                        form="asset-create-form"
                        class="btn btn-primary w-100 mt-3"
                        @disabled($sites->isEmpty())
                    >
                        <i class="bi bi-check2" aria-hidden="true"></i>
                        ثبت دارایی
                    </button>

                </section>

            </div>

        </aside>

    </div>

</div>

@endsection
