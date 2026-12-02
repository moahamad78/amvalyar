@extends('layouts.app')

@section('title','ثبت دارایی')

@section('content')

<div class="container py-2">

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

    <form
        enctype="multipart/form-data"
        action="{{ route('assets.store') }}"
        method="POST"
        autocomplete="off"
    >

        @csrf

        @php($asset = null)

        @include('assets.form')

        <div class="card mt-3">
            <div class="card-body d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <div class="text-muted small">
                    کد دائمی دارایی پس از تأیید پرونده صادر می‌شود.
                </div>

                <div class="d-flex gap-2">
                    <a href="{{ route('assets.index') }}" class="btn btn-outline-secondary">انصراف</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check2" aria-hidden="true"></i>
                        ثبت دارایی
                    </button>
                </div>
            </div>
        </div>

    </form>

</div>

@endsection
