@extends('layouts.app')

@section('title', 'جزئیات دارایی')

@section('content')

@php
    $statusLabels = [
        'warehouse' => 'موجود در انبار',
        'assigned' => 'تحویل‌شده',
        'destroyed' => 'اسقاط‌شده',
    ];

    $statusIcons = [
        'warehouse' => 'boxes',
        'assigned' => 'person-check',
        'destroyed' => 'x-octagon',
    ];

    $statusClasses = [
        'warehouse' => 'text-bg-success',
        'assigned' => 'text-bg-primary',
        'destroyed' => 'text-bg-danger',
    ];

    $typeLabels = [
        'delivery' => 'تحویل',
        'transfer' => 'انتقال',
        'return' => 'بازگشت به انبار',
        'destroy' => 'اسقاط',
    ];
@endphp

<div class="container py-2">

    <x-page-header
        eyebrow="پروندهٔ دارایی"
        title="جزئیات دارایی"
        :subtitle="$asset->title"
    >
        <x-slot:actions>

            @if(app(\App\Services\RoleAccessService::class)->financialEdit(auth()->user()))
                <a href="{{ route('assets.financial.edit', $asset) }}" class="btn btn-outline-success">
                    <i class="bi bi-cash-coin" aria-hidden="true"></i>
                    کنترل مالی
                </a>
            @endif

            @if(
                auth()->user()->isSuperAdmin()
                || auth()->user()->hasPermission('assets.edit')
            )
                <a href="{{ route('assets.edit', $asset) }}" class="btn btn-primary">
                    <i class="bi bi-pencil-square" aria-hidden="true"></i>
                    ویرایش دارایی
                </a>
            @endif

            <a href="{{ route('assets.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                بازگشت
            </a>

        </x-slot:actions>
    </x-page-header>


    <section class="asset-hero mb-4">

        @if($asset->primaryPhoto)
            <img
                class="asset-figure"
                src="{{ $asset->primaryPhoto->displayUrl() }}"
                alt="تصویر {{ $asset->title }}"
            >
        @else
            <div class="asset-figure asset-figure--empty" aria-hidden="true">
                <i class="bi bi-image"></i>
            </div>
        @endif

        <div>

            <div class="d-flex align-items-center gap-2 flex-wrap">

                <h2>{{ $asset->title }}</h2>

                <span class="badge {{ $statusClasses[$asset->status] ?? 'text-bg-secondary' }}">
                    <i class="bi bi-{{ $statusIcons[$asset->status] ?? 'dot' }}" aria-hidden="true"></i>
                    {{ $statusLabels[$asset->status] ?? $asset->status }}
                </span>

            </div>

            <div class="asset-meta">

                <span>
                    <i class="bi bi-upc" aria-hidden="true"></i>
                    {{ $asset->asset_code ?? 'کد پلاک هنوز صادر نشده' }}
                </span>

                <span>
                    <i class="bi bi-tags" aria-hidden="true"></i>
                    {{ $asset->category?->name ?? 'بدون دسته‌بندی' }}
                </span>

                <span>
                    <i class="bi bi-person" aria-hidden="true"></i>

                    @if($asset->status === 'assigned' && $currentHolder)
                        {{ $currentHolder->name }}
                    @elseif($asset->status === 'warehouse')
                        در انبار
                    @elseif($asset->status === 'destroyed')
                        اسقاط‌شده
                    @else
                        نامشخص
                    @endif
                </span>

                <span>
                    <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    {{ $asset->currentSite?->name ?? $asset->currentLocation?->name ?? 'محل نامشخص' }}
                </span>

            </div>

        </div>

    </section>


    @include('assets.partials.photos', ['asset' => $asset])


    @if(auth()->user() && app(\App\Services\RoleAccessService::class)->financial(auth()->user()))
        <div class="card mb-4">

            <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <span>
                    <i class="bi bi-receipt" aria-hidden="true"></i>
                    اطلاعات مالی و مستند تحصیل
                </span>

                @if(app(\App\Services\RoleAccessService::class)->financialEdit(auth()->user()))
                    <a href="{{ route('assets.financial.edit', $asset) }}" class="btn btn-sm btn-outline-success">
                        ویرایش کنترل‌شده
                    </a>
                @endif
            </div>

            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">تاریخ تحصیل</div><div class="asset-fact-value">{{ \App\Support\JalaliDate::date($asset->purchase_date) }}</div></div></div>
                    <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">بهای تحصیل (ریال)</div><div class="asset-fact-value">{{ number_format((float) ($asset->purchase_price ?? 0)) }}</div></div></div>
                    <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">تأمین‌کننده</div><div class="asset-fact-value">{{ $asset->supplier_name ?: '-' }}</div></div></div>
                    <div class="col-md-3"><div class="asset-fact"><div class="asset-fact-label">شماره سند تحصیل</div><div class="asset-fact-value">{{ $asset->acquisition_document_number ?: '-' }}</div></div></div>
                </div>
            </div>

        </div>
    @endif


    <div class="card mb-4">

        <div class="card-header">
            <i class="bi bi-card-list" aria-hidden="true"></i>
            مشخصات دارایی
        </div>

        <div class="card-body">

            <div class="row g-3">

                <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">عنوان</div><div class="asset-fact-value">{{ $asset->title }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">دسته‌بندی</div><div class="asset-fact-value">{{ $asset->category?->name ?? '-' }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">کد اموال</div><div class="asset-fact-value">{{ $asset->asset_code ?? '-' }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">کد انبار</div><div class="asset-fact-value">{{ $asset->inventory_code ?? '-' }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">برند</div><div class="asset-fact-value">{{ $asset->brand ?? '-' }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">مدل</div><div class="asset-fact-value">{{ $asset->model ?? '-' }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">شماره سریال</div><div class="asset-fact-value">{{ $asset->serial_number ?? '-' }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">سازنده</div><div class="asset-fact-value">{{ $asset->manufacturer ?? '-' }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">کشور سازنده</div><div class="asset-fact-value">{{ $asset->country ?? '-' }}</div></div></div>

            </div>

        </div>

    </div>


    @if(
        auth()->user()->isSuperAdmin()
        || auth()->user()->hasPermission('asset_repairs.view')
    )
        @php
            $repairStatusLabels = [
                'draft' => 'پیش‌نویس',
                'submitted' => 'ارسال‌شده',
                'in_review' => 'در حال بررسی',
                'approved' => 'تأییدشده',
                'in_repair' => 'در حال تعمیر',
                'completed' => 'تکمیل‌شده',
                'rejected' => 'ردشده',
                'cancelled' => 'لغوشده',
            ];

            $repairPriorityLabels = [
                'low' => 'کم',
                'normal' => 'عادی',
                'high' => 'زیاد',
                'critical' => 'بحرانی',
            ];
        @endphp

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <div>
                    <span>
                        <i class="bi bi-tools" aria-hidden="true"></i>
                        سوابق تعمیر و نگهداری
                    </span>
                    <div class="small fw-normal text-muted">پرونده تعمیراتی این دارایی</div>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    @if(
                        auth()->user()->company_id !== null
                        && auth()->user()->hasPermission('asset_repairs.create')
                        && $asset->is_active
                        && $asset->status !== 'destroyed'
                    )
                        <a class="btn btn-sm btn-primary" href="{{ route('asset-repairs.create', ['asset_id' => $asset->id]) }}">
                            <i class="bi bi-plus-lg" aria-hidden="true"></i>
                            درخواست تعمیر جدید
                        </a>
                    @endif

                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('asset-repairs.index', ['asset_id' => $asset->id]) }}">
                        مشاهده در کارتابل تعمیرات
                    </a>
                </div>
            </div>

            <div class="card-body">

                <div class="row g-3 mb-4">
                    <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">کل سوابق</div><div class="asset-fact-value fs-5">{{ $repairSummary['total'] }}</div></div></div>
                    <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">پرونده باز</div><div class="asset-fact-value fs-5">{{ $repairSummary['open'] }}</div></div></div>
                    <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">تعمیر تکمیل‌شده</div><div class="asset-fact-value fs-5">{{ $repairSummary['completed'] }}</div></div></div>
                    <div class="col-6 col-lg-3"><div class="asset-fact"><div class="asset-fact-label">جمع هزینه واقعی</div><div class="asset-fact-value">{{ number_format((float) $repairSummary['actual_cost'], 2) }}</div></div></div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                        <tr>
                            <th>#</th>
                            <th>عنوان</th>
                            <th>اولویت</th>
                            <th>وضعیت</th>
                            <th>هزینه برآوردی</th>
                            <th>هزینه واقعی</th>
                            <th>گزارش</th>
                            <th>شروع</th>
                            <th>پایان</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($asset->repairRequests as $repair)
                            <tr>
                                <td>{{ $repair->id }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $repair->title }}</div>
                                    <div class="small text-muted">
                                        {{ $repair->requesterUser?->name ?? '—' }}
                                    </div>
                                </td>
                                <td>{{ $repairPriorityLabels[$repair->priority] ?? $repair->priority }}</td>
                                <td>{{ $repairStatusLabels[$repair->status] ?? $repair->status }}</td>
                                <td>
                                    {{ $repair->estimated_cost !== null ? number_format((float) $repair->estimated_cost, 2) : '—' }}
                                </td>
                                <td>
                                    {{ $repair->actual_cost !== null ? number_format((float) $repair->actual_cost, 2) : '—' }}
                                </td>
                                <td>{{ $repair->reported_at ? \App\Support\JalaliDate::dateTime($repair->reported_at) : '—' }}</td>
                                <td>{{ $repair->started_at ? \App\Support\JalaliDate::dateTime($repair->started_at) : '—' }}</td>
                                <td>{{ $repair->completed_at ? \App\Support\JalaliDate::dateTime($repair->completed_at) : '—' }}</td>
                                <td>
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('asset-repairs.show', $repair) }}">
                                        پرونده
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10">
                                    <div class="app-empty-state">
                                        <i class="bi bi-wrench" aria-hidden="true"></i>
                                        هنوز سابقه تعمیر برای این دارایی ثبت نشده است.
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>

            </div>
        </div>
    @endif


    <div class="card">

        <div class="card-header d-flex justify-content-between align-items-center gap-2">
            <span>
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                تاریخچه گردش اموال
            </span>

            <span class="badge text-bg-secondary">
                {{ $asset->transactions->count() }} رکورد
            </span>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead>
                        <tr>
                            <th>#</th>
                            <th>عملیات</th>
                            <th>از</th>
                            <th>به</th>
                            <th>پلاک</th>
                            <th>ثبت‌کننده</th>
                            <th>تاریخ</th>
                            <th>توضیحات</th>
                        </tr>
                    </thead>

                    <tbody>

                    @forelse($asset->transactions as $transaction)

                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $typeLabels[$transaction->type] ?? $transaction->type }}</td>
                            <td>{{ $transaction->fromUser?->name ?? 'انبار' }}</td>
                            <td>
                                @if($transaction->toUser)
                                    {{ $transaction->toUser->name }}
                                @elseif($transaction->type === 'return')
                                    انبار
                                @elseif($transaction->type === 'destroy')
                                    اسقاط
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $transaction->plate_number ?? '-' }}</td>
                            <td>{{ $transaction->creator?->name ?? '-' }}</td>
                            <td>{{ \App\Support\JalaliDate::dateTime($transaction->created_at) }}</td>
                            <td>{{ $transaction->description ?? '-' }}</td>
                        </tr>

                    @empty

                        <tr>
                            <td colspan="8">
                                <div class="app-empty-state">
                                    <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
                                    هنوز گردش اموالی ثبت نشده است.
                                </div>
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
