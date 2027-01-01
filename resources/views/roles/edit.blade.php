@extends('layouts.app')

@section('title', 'ویرایش نقش')

@section('content')

<div class="container py-2">

    <x-page-header
        eyebrow="مدیریت دسترسی"
        title="ویرایش نقش: {{ $role->display_name }}"
        subtitle="نام فنی: {{ $role->name }}"
    >
        <x-slot:actions>
            <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                بازگشت به نقش‌ها
            </a>
        </x-slot:actions>
    </x-page-header>

    @include('partials.alerts')

    @if($role->is_system)
        <div class="alert alert-info d-flex align-items-center gap-2">
            <i class="bi bi-shield-lock" aria-hidden="true"></i>
            <div>
                این یک نقش سیستمی است. نام داخلی آن ثابت می‌ماند، اما مدیر ارشد می‌تواند سطح دسترسی آن را مدیریت کند.
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('roles.update', $role) }}">
        @csrf
        @method('PUT')

        <div class="row g-4">
            <div class="col-xl-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h2 class="h6 text-uppercase text-muted mb-3">اطلاعات نقش</h2>

                        <div class="mb-3">
                            <label for="name" class="form-label">نام داخلی نقش</label>
                            <input type="text" id="name" name="name"
                                   class="form-control @error('name') is-invalid @enderror"
                                   value="{{ old('name', $role->name) }}" dir="ltr" @readonly($role->is_system) required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="mb-3">
                            <label for="display_name" class="form-label">عنوان نمایشی</label>
                            <input type="text" id="display_name" name="display_name"
                                   class="form-control @error('display_name') is-invalid @enderror"
                                   value="{{ old('display_name', $role->display_name) }}" required>
                            @error('display_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">توضیحات</label>
                            <textarea id="description" name="description" class="form-control" rows="3">{{ old('description', $role->description) }}</textarea>
                        </div>

                        <div class="form-check form-switch">
                            <input type="checkbox" id="is_active" name="is_active" value="1"
                                   class="form-check-input" @checked(old('is_active', $role->is_active))>
                            <label for="is_active" class="form-check-label">نقش فعال باشد</label>
                        </div>

                        <div class="small text-muted mt-3">
                            تعداد کاربران دارای این نقش:
                            <strong>{{ $role->users()->count() }}</strong>
                        </div>
                    </div>
                    <div class="card-footer bg-white d-flex gap-2 p-3">
                        <button type="submit" class="btn btn-primary flex-grow-1">
                            <i class="bi bi-check2" aria-hidden="true"></i>
                            ذخیره تغییرات
                        </button>
                        <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">بازگشت</a>
                    </div>
                </div>
            </div>

            <div class="col-xl-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <h2 class="h5 mb-1">سطح دسترسی</h2>
                            <div class="text-muted small">
                                تغییرات این بخش پس از ذخیره، بلافاصله روی کاربران دارای این نقش اعمال می‌شود.
                            </div>
                        </div>

                        @if($canManagePermissions)
                            @include('roles._permission-picker', [
                                'permissionCatalog' => $permissionCatalog,
                                'checkedPermissions' => $selectedPermissions,
                            ])
                        @else
                            <div class="alert alert-warning mb-0">
                                شما اجازه تغییر سطح دسترسی این نقش را ندارید.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

@endsection
