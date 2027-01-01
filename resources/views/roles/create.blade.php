@extends('layouts.app')

@section('title', 'افزودن نقش')

@section('content')

<div class="container py-2">

    <x-page-header
        eyebrow="مدیریت دسترسی"
        title="افزودن نقش جدید"
        subtitle="{{ auth()->user()->isSuperAdmin() ? 'نقش سیستمی جدید برای کل سامانه ساخته می‌شود.' : 'نقش جدید فقط متعلق به شرکت شما خواهد بود.' }}"
    >
        <x-slot:actions>
            <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                بازگشت به نقش‌ها
            </a>
        </x-slot:actions>
    </x-page-header>

    @include('partials.alerts')

    <form method="POST" action="{{ route('roles.store') }}">
        @csrf

        <div class="row g-4">
            <div class="col-xl-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h2 class="h6 text-uppercase text-muted mb-3">اطلاعات نقش</h2>

                        <div class="mb-3">
                            <label for="name" class="form-label">نام داخلی نقش</label>
                            <input type="text" id="name" name="name"
                                   class="form-control @error('name') is-invalid @enderror"
                                   value="{{ old('name') }}" placeholder="warehouse_operator" dir="ltr" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">انگلیسی و بدون فاصله باشد؛ برای اتصال فنی استفاده می‌شود.</div>
                        </div>

                        <div class="mb-3">
                            <label for="display_name" class="form-label">عنوان نمایشی</label>
                            <input type="text" id="display_name" name="display_name"
                                   class="form-control @error('display_name') is-invalid @enderror"
                                   value="{{ old('display_name') }}" placeholder="کاربر انبار" required>
                            @error('display_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">توضیحات</label>
                            <textarea id="description" name="description" class="form-control" rows="3"
                                      placeholder="این نقش برای چه کاری استفاده می‌شود؟">{{ old('description') }}</textarea>
                        </div>

                        <div class="form-check form-switch">
                            <input type="checkbox" id="is_active" name="is_active" value="1"
                                   class="form-check-input" @checked(old('is_active', true))>
                            <label for="is_active" class="form-check-label">نقش فعال باشد</label>
                        </div>
                    </div>
                    <div class="card-footer bg-white d-flex gap-2 p-3">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="bi bi-check2" aria-hidden="true"></i>
                            ایجاد نقش
                        </button>
                        <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">انصراف</a>
                    </div>
                </div>
            </div>

            <div class="col-xl-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <h2 class="h5 mb-1">سطح دسترسی</h2>
                            <div class="text-muted small">
                                بخش‌ها را جست‌وجو کنید و هر دسترسی را جداگانه انتخاب کنید. با «همه» در هر بخش، همه دسترسی‌های آن بخش انتخاب می‌شود.
                            </div>
                        </div>

                        @if($canManagePermissions)
                            @include('roles._permission-picker', [
                                'permissionCatalog' => $permissionCatalog,
                                'checkedPermissions' => old('permission_ids', []),
                            ])
                        @else
                            <div class="alert alert-warning mb-0">
                                شما اجازه تغییر سطح دسترسی نقش‌ها را ندارید.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

@endsection
