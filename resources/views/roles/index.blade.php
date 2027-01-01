@extends('layouts.app')

@section('title', 'مدیریت نقش‌ها')

@section('content')

<div class="container py-2">

    <x-page-header
        eyebrow="مدیریت دسترسی"
        title="نقش‌ها و سطوح دسترسی"
        subtitle="{{ auth()->user()->isSuperAdmin() ? 'نقش‌های سیستمی و سازمانی سامانه' : 'نقش‌های قابل استفاده در شرکت '.(auth()->user()->company?->name ?? '') }}"
    >
        <x-slot:actions>
            <a href="{{ route('roles.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                افزودن نقش
            </a>
        </x-slot:actions>
    </x-page-header>

    @include('partials.alerts')

    @if(session()->has('errors'))
        <div class="alert alert-danger">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="row g-3 mb-4">
        @foreach([
            ['کل نقش‌ها', $stats['all'], 'shield-lock', 'text-primary'],
            ['نقش‌های فعال', $stats['active'], 'check2-circle', 'text-success'],
            ['نقش‌های سیستمی', $stats['system'], 'stars', 'text-warning'],
            ['کاربران دارای نقش', $stats['users'], 'people', 'text-info'],
        ] as [$label, $value, $icon, $class])
            <div class="col-lg-3 col-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="d-grid {{ $class }}"
                              style="width:44px;height:44px;place-items:center;border-radius:12px;background:color-mix(in srgb, currentColor 12%, #fff);">
                            <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
                        </span>
                        <div>
                            <div class="text-muted small">{{ $label }}</div>
                            <div class="fs-4 fw-bold">{{ number_format($value) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('roles.index') }}" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label" for="roleSearch">جست‌وجوی نقش</label>
                    <input type="text" id="roleSearch" name="q" class="form-control"
                           value="{{ $search }}" placeholder="نام داخلی، عنوان یا توضیحات">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="roleStatus">وضعیت</label>
                    <select id="roleStatus" name="status" class="form-select">
                        <option value="all" @selected($status === 'all')>همه نقش‌ها</option>
                        <option value="active" @selected($status === 'active')>فعال</option>
                        <option value="inactive" @selected($status === 'inactive')>غیرفعال</option>
                        <option value="system" @selected($status === 'system')>سیستمی</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">اعمال فیلتر</button>
                    <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">پاک کردن</a>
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
                        <th>نقش</th>
                        <th>نام داخلی</th>
                        @if(auth()->user()->isSuperAdmin())
                            <th>مالک</th>
                        @endif
                        <th>دسترسی‌ها</th>
                        <th>کاربران</th>
                        <th>وضعیت</th>
                        <th class="text-end">عملیات</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($roles as $role)
                        <tr>
                            <td>
                                <div class="fw-semibold">
                                    {{ $role->display_name }}
                                    @if($role->is_system)
                                        <span class="badge text-bg-dark ms-1">سیستمی</span>
                                    @endif
                                </div>
                                @if($role->description)
                                    <div class="small text-muted">{{ \Illuminate\Support\Str::limit($role->description, 70) }}</div>
                                @endif
                            </td>
                            <td><code>{{ $role->name }}</code></td>
                            @if(auth()->user()->isSuperAdmin())
                                <td>
                                    @if($role->is_system)
                                        کل سامانه
                                    @elseif($role->company)
                                        {{ $role->company->name }}
                                    @else
                                        عمومی
                                    @endif
                                </td>
                            @endif
                            <td>
                                <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle">
                                    {{ number_format($role->permissions_count) }} دسترسی
                                </span>
                            </td>
                            <td>{{ number_format($role->users_count) }}</td>
                            <td>
                                @if($role->is_active)
                                    <span class="badge text-bg-success">فعال</span>
                                @else
                                    <span class="badge text-bg-danger">غیرفعال</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-2">
                                    @if(!$role->is_system || auth()->user()->isSuperAdmin())
                                        <a href="{{ route('roles.edit', $role) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-sliders" aria-hidden="true"></i>
                                            سطح دسترسی
                                        </a>
                                    @endif

                                    @if(!$role->is_system)
                                        <form method="POST" action="{{ route('roles.destroy', $role) }}"
                                              onsubmit="return confirm('آیا از حذف این نقش مطمئن هستید؟');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-trash" aria-hidden="true"></i>
                                                حذف
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->isSuperAdmin() ? 7 : 6 }}" class="text-center text-muted py-5">
                                نقشی مطابق فیلتر پیدا نشد.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@endsection
