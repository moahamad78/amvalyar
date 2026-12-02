@extends('layouts.app')

@section('title','ویرایش دارایی')

@section('content')

<div class="container py-2">

    <x-page-header
        eyebrow="پروندهٔ دارایی"
        title="ویرایش دارایی"
        :subtitle="$asset->title.(($asset->asset_code) ? ' — '.$asset->asset_code : '')"
    >
        <x-slot:actions>
            <a href="{{ route('assets.show', $asset) }}" class="btn btn-outline-primary">
                <i class="bi bi-eye" aria-hidden="true"></i>
                مشاهدهٔ پرونده
            </a>

            <a href="{{ route('assets.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                بازگشت
            </a>
        </x-slot:actions>
    </x-page-header>

    @include('partials.alerts')

    <form
        enctype="multipart/form-data"
        action="{{ route('assets.update',$asset) }}"
        method="POST"
    >

        @csrf
        @method('PUT')

        @include('assets.form')

        <div class="card mt-3">
            <div class="card-body d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <div class="text-muted small">
                    تغییر دسته‌بندی یا نوع دارایی کددار، علت مستند لازم دارد.
                </div>

                <div class="d-flex gap-2">
                    <a href="{{ route('assets.show', $asset) }}" class="btn btn-outline-secondary">انصراف</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check2" aria-hidden="true"></i>
                        ذخیره تغییرات
                    </button>
                </div>
            </div>
        </div>

    </form>

    @include('assets.partials.photos', ['asset' => $asset])

</div>

@endsection
