@extends('layouts.app')

@section('title', 'بررسی تأیید')

@section('content')

@php

$priorityLabels = [
    'low' => 'کم',
    'normal' => 'عادی',
    'high' => 'زیاد',
    'urgent' => 'فوری',
];

$movementTypeLabels = [
    'transfer' => 'انتقال به شخص دیگر',
    'return' => 'عودت به انبار',
    'disposal' => 'اسقاط',
];

$movementStatusLabels = [
    'draft' => 'پیش‌نویس',
    'submitted' => 'در گردش تأیید',
    'approved' => 'تأییدشده',
    'rejected' => 'ردشده',
    'completed' => 'تکمیل‌شده',
    'cancelled' => 'لغوشده',
];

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

$actionLabels = [
    'approve' => 'تأیید',
    'reject' => 'رد',
    'reactivate' => 'بازگشت مرحله',
    'complete' => 'تکمیل',
    'cancel' => 'لغو',
    'role_signature' => 'امضای عضو نقش',
    'condition_passed' => 'عبور از کنترل خودکار',
    'condition_skipped' => 'رد شدن کنترل اختیاری',
    'condition_failed' => 'ناموفق در کنترل خودکار',
    'notification_recorded' => 'ثبت اعلان داخلی',
    'system_action_completed' => 'اجرای اقدام سیستمی',
];

@endphp


<div class="container py-4">

    @if($errors->any())

        <div class="alert alert-danger">

            <strong>
                عملیات انجام نشد.
            </strong>

            <ul class="mb-0 mt-2">

                @foreach($errors->all() as $error)

                    <li>
                        {{ $error }}
                    </li>

                @endforeach

            </ul>

        </div>

    @endif


    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>

            <h2 class="mb-1">
                بررسی درخواست
            </h2>

            <div class="text-muted">
                {{ $step->instance->workflow_name }}
            </div>

        </div>


        <a
            href="{{ route('approvals.index') }}"
            class="btn btn-outline-secondary"
        >
            بازگشت به کارتابل
        </a>

    </div>


    <form
        method="POST"
        action="{{ route('approvals.act', $step) }}"
    >

        @csrf


        <div class="row g-4">

            <div class="col-lg-8">


                {{-- ========================================================= --}}
                {{-- INVENTORY REQUEST DETAILS                               --}}
                {{-- ========================================================= --}}

                @if($inventoryRequest)

                    <div class="card shadow-sm mb-4">

                        <div class="card-header">
                            <strong>
                                مشخصات درخواست کالا
                            </strong>
                        </div>


                        <div class="card-body">

                            <div class="row g-3">

                                <div class="col-md-4">

                                    <div class="text-muted small">
                                        شماره درخواست
                                    </div>

                                    <strong dir="ltr">
                                        {{ $inventoryRequest->request_number }}
                                    </strong>

                                </div>


                                <div class="col-md-4">

                                    <div class="text-muted small">
                                        درخواست‌کننده
                                    </div>

                                    <strong>
                                        {{ $inventoryRequest->requesterEmployee?->display_name ?? '-' }}
                                    </strong>

                                </div>


                                <div class="col-md-4">

                                    <div class="text-muted small">
                                        اولویت
                                    </div>

                                    <strong>
                                        {{ $priorityLabels[$inventoryRequest->priority] ?? $inventoryRequest->priority }}
                                    </strong>

                                </div>


                                <div class="col-md-4">

                                    <div class="text-muted small">
                                        سایت
                                    </div>

                                    <strong>
                                        {{ $inventoryRequest->site?->name ?? '-' }}
                                    </strong>

                                </div>


                                <div class="col-md-4">

                                    <div class="text-muted small">
                                        واحد سازمانی
                                    </div>

                                    <strong>
                                        {{ $inventoryRequest->department?->name ?? '-' }}
                                    </strong>

                                </div>


                                <div class="col-md-4">

                                    <div class="text-muted small">
                                        تعداد اقلام
                                    </div>

                                    <strong>
                                        {{ $inventoryRequest->items->count() }}
                                    </strong>

                                </div>


                                <div class="col-12">

                                    <div class="text-muted small">
                                        هدف / علت درخواست
                                    </div>

                                    <div>
                                        {{ $inventoryRequest->purpose ?: '-' }}
                                    </div>

                                </div>


                                @if($inventoryRequest->description)

                                    <div class="col-12">

                                        <div class="text-muted small">
                                            توضیحات درخواست‌کننده
                                        </div>

                                        <div>
                                            {{ $inventoryRequest->description }}
                                        </div>

                                    </div>

                                @endif

                            </div>

                        </div>

                    </div>


                    {{-- ===================================================== --}}
                    {{-- ITEMS                                                --}}
                    {{-- ===================================================== --}}

                    <div class="card shadow-sm mb-4">

                        <div class="card-header d-flex justify-content-between">

                            <strong>
                                اقلام درخواست
                            </strong>

                            @if($canEditItemDecision)

                                <span class="text-muted small">
                                    تعداد تأییدشده هر قلم را مشخص کنید.
                                </span>

                            @endif

                        </div>


                        <div class="table-responsive">

                            <table class="table table-bordered align-middle mb-0">

                                <thead>

                                    <tr>

                                        <th style="width:60px">
                                            ردیف
                                        </th>

                                        <th>
                                            کد کالا
                                        </th>

                                        <th>
                                            نام کالا
                                        </th>

                                        <th>
                                            واحد
                                        </th>

                                        <th style="width:140px">
                                            تعداد درخواستی
                                        </th>

                                        <th style="width:160px">
                                            تعداد تأییدشده
                                        </th>

                                        <th>
                                            توضیحات درخواست
                                        </th>

                                        <th>
                                            توضیح تصمیم
                                        </th>

                                    </tr>

                                </thead>


                                <tbody>

                                    @foreach($inventoryRequest->items as $item)

                                        <tr>

                                            <td>
                                                {{ $loop->iteration }}
                                            </td>


                                            <td dir="ltr">
                                                {{ $item->item_code ?: '-' }}
                                            </td>


                                            <td>
                                                <strong>
                                                    {{ $item->item_name }}
                                                </strong>
                                            </td>


                                            <td>
                                                {{ $item->unit ?: '-' }}
                                            </td>


                                            <td>

                                                <strong>
                                                    {{ rtrim(rtrim(number_format((float) $item->requested_quantity, 3, '.', ''), '0'), '.') }}
                                                </strong>

                                            </td>


                                            <td>

                                                @if($canEditItemDecision)

                                                    <input
                                                        type="number"
                                                        step="0.001"
                                                        min="0"
                                                        max="{{ $item->requested_quantity }}"
                                                        name="items[{{ $item->id }}][approved_quantity]"
                                                        class="form-control"
                                                        required
                                                        value="{{ old(
                                                            'items.' . $item->id . '.approved_quantity',
                                                            $item->approved_quantity ?? $item->requested_quantity
                                                        ) }}"
                                                    >

                                                @else

                                                    <strong>
                                                        @if($item->approved_quantity !== null)

                                                            {{ rtrim(rtrim(number_format((float) $item->approved_quantity, 3, '.', ''), '0'), '.') }}

                                                        @else

                                                            هنوز تعیین نشده

                                                        @endif
                                                    </strong>

                                                @endif

                                            </td>


                                            <td>
                                                {{ $item->description ?: '-' }}
                                            </td>


                                            <td>

                                                @if($canEditItemDecision)

                                                    <input
                                                        type="text"
                                                        name="items[{{ $item->id }}][decision_note]"
                                                        class="form-control"
                                                        value="{{ old(
                                                            'items.' . $item->id . '.decision_note',
                                                            $item->decision_note
                                                        ) }}"
                                                        placeholder="اختیاری"
                                                    >

                                                @else

                                                    {{ $item->decision_note ?: '-' }}

                                                @endif

                                            </td>

                                        </tr>

                                    @endforeach

                                </tbody>

                            </table>

                        </div>


                        @if($canEditItemDecision)

                            <div class="card-footer text-muted small">

                                مقدار صفر یعنی آن قلم تأیید نشده است.
                                تعداد تأییدشده نمی‌تواند بیشتر از تعداد درخواستی باشد.

                            </div>

                        @endif

                    </div>

                @endif



                {{-- ========================================================= --}}
                {{-- ASSET MOVEMENT REQUEST                                   --}}
                {{-- ========================================================= --}}

                @if($movementRequest)

                    <div class="card shadow-sm mb-4">

                        <div class="card-header">
                            <strong>
                                مشخصات درخواست جابه‌جایی اموال
                            </strong>
                        </div>

                        <div class="card-body">

                            <div class="row g-3">

                                <div class="col-md-6">
                                    <div class="text-muted small">
                                        مال
                                    </div>
                                    <strong>
                                        {{ $movementRequest->asset?->title ?? '—' }}
                                    </strong>
                                </div>

                                <div class="col-md-6">
                                    <div class="text-muted small">
                                        پلاک اموال
                                    </div>
                                    <strong dir="ltr">
                                        {{ $movementRequest->asset?->asset_code ?? '—' }}
                                    </strong>
                                </div>

                                <div class="col-md-4">
                                    <div class="text-muted small">
                                        نوع درخواست
                                    </div>
                                    <strong>
                                        {{ $movementTypeLabels[$movementRequest->movement_type] ?? $movementRequest->movement_type }}
                                    </strong>
                                </div>

                                <div class="col-md-4">
                                    <div class="text-muted small">
                                        درخواست‌کننده
                                    </div>
                                    <strong>
                                        {{ $movementRequest->requesterEmployee?->display_name ?? $movementRequest->requesterUser?->name ?? '—' }}
                                    </strong>
                                </div>

                                <div class="col-md-4">
                                    <div class="text-muted small">
                                        وضعیت
                                    </div>
                                    <strong>
                                        {{ $movementStatusLabels[$movementRequest->status] ?? $movementRequest->status }}
                                    </strong>
                                </div>

                                @if($movementRequest->movement_type === 'transfer')
                                    <div class="col-md-6">
                                        <div class="text-muted small">
                                            تحویل‌گیرنده جدید
                                        </div>
                                        <strong>
                                            {{ $movementRequest->targetEmployee?->display_name
                                                ?? $movementRequest->targetUser?->name
                                                ?? $movementRequest->targetUser?->username
                                                ?? '—' }}
                                        </strong>
                                    </div>
                                @endif

                                <div class="col-md-6">
                                    <div class="text-muted small">
                                        تاریخ ارسال
                                    </div>
                                    <strong>
                                        {{ \App\Support\JalaliDate::dateTime($movementRequest->submitted_at) }}
                                    </strong>
                                </div>

                                <div class="col-12">
                                    <div class="text-muted small">
                                        علت درخواست
                                    </div>
                                    <div>
                                        {{ $movementRequest->reason ?: '—' }}
                                    </div>
                                </div>

                                @if($movementRequest->notes)
                                    <div class="col-12">
                                        <div class="text-muted small">
                                            توضیحات
                                        </div>
                                        <div>
                                            {{ $movementRequest->notes }}
                                        </div>
                                    </div>
                                @endif

                            </div>

                        </div>

                    </div>

                @endif


                {{-- ========================================================= --}}
                {{-- ASSET REPAIR REQUEST                                     --}}
                {{-- ========================================================= --}}

                @if($repairRequest)

                    <div class="card shadow-sm mb-4">

                        <div class="card-header">
                            <strong>
                                مشخصات درخواست تعمیر
                            </strong>
                        </div>

                        <div class="card-body">

                            <div class="row g-3">

                                <div class="col-md-6">
                                    <div class="text-muted small">
                                        مال
                                    </div>
                                    <strong>
                                        {{ $repairRequest->asset?->title ?? '—' }}
                                    </strong>
                                </div>

                                <div class="col-md-6">
                                    <div class="text-muted small">
                                        پلاک اموال
                                    </div>
                                    <strong dir="ltr">
                                        {{ $repairRequest->asset?->asset_code ?? '—' }}
                                    </strong>
                                </div>

                                <div class="col-md-6">
                                    <div class="text-muted small">
                                        درخواست‌کننده
                                    </div>
                                    <strong>
                                        {{ $repairRequest->requesterEmployee?->display_name ?? $repairRequest->requesterUser?->name ?? '—' }}
                                    </strong>
                                </div>

                                <div class="col-md-6">
                                    <div class="text-muted small">
                                        وضعیت
                                    </div>
                                    <strong>
                                        {{ $repairStatusLabels[$repairRequest->status] ?? $repairRequest->status }}
                                    </strong>
                                </div>

                                <div class="col-12">
                                    <div class="text-muted small">
                                        عنوان / شرح خرابی
                                    </div>
                                    <strong>
                                        {{ $repairRequest->title ?: '—' }}
                                    </strong>
                                    <div>
                                        {{ $repairRequest->problem_description ?: '' }}
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="text-muted small">
                                        تاریخ ارسال
                                    </div>
                                    <strong>
                                        {{ \App\Support\JalaliDate::dateTime($repairRequest->submitted_at) }}
                                    </strong>
                                </div>

                            </div>

                        </div>

                    </div>

                @endif



                {{-- ========================================================= --}}
                {{-- WAREHOUSE ASSET ALLOCATION                               --}}
                {{-- ========================================================= --}}

                @if($warehouseAllocationMode)

                    <div class="card shadow-sm mb-4">

                        <div class="card-header">

                            <strong>
                                تخصیص اموال از موجودی انبار
                            </strong>

                            <div class="text-muted small mt-1">

                                دارایی واقعی مربوط به هر قلم را انتخاب کنید.
                                انتخاب‌ها فعلاً رزرو می‌شوند و تحویل نهایی انجام نمی‌شود.

                            </div>

                        </div>


                        <div class="card-body">

                            @foreach($inventoryRequest->items as $item)

                                @php

                                    $itemAllocations =
                                        $warehouseAllocations->get(
                                            $item->id,
                                            collect()
                                        );

                                    $currentAssetIds =
                                        $itemAllocations
                                            ->pluck('asset_id')
                                            ->map(
                                                fn ($id) => (int) $id
                                            )
                                            ->all();

                                    $approvedQty =
                                        (int) round(
                                            (float) (
                                                $item->approved_quantity
                                                ?? 0
                                            )
                                        );

                                @endphp


                                <div class="border rounded p-3 mb-3">

                                    <div class="d-flex justify-content-between align-items-center mb-3">

                                        <div>

                                            <strong>
                                                {{ $item->item_name }}
                                            </strong>

                                            <div class="text-muted small mt-1">

                                                درخواستی:
                                                {{ $item->requested_quantity }}

                                                |

                                                تأییدشده:
                                                {{ $item->approved_quantity ?? 0 }}

                                                |

                                                رزروشده:
                                                {{ count($currentAssetIds) }}

                                            </div>

                                        </div>


                                        <span class="badge bg-secondary">

                                            نیاز به
                                            {{ $approvedQty }}
                                            دارایی

                                        </span>

                                    </div>


                                    @if($approvedQty <= 0)

                                        <div class="alert alert-secondary mb-0">

                                            این قلم توسط مدیر تأیید نشده است.

                                        </div>

                                    @else

                                        @if($itemAllocations->isNotEmpty())

                                            <div class="mb-3">

                                                <div class="fw-bold mb-2">
                                                    اموال رزروشده فعلی
                                                </div>


                                                @foreach($itemAllocations as $allocation)

                                                    <label class="border rounded p-2 d-block mb-2">

                                                        <input
                                                            type="checkbox"
                                                            name="allocations[{{ $item->id }}][]"
                                                            value="{{ $allocation->asset_id }}"
                                                            checked
                                                        >

                                                        <strong class="me-2">
                                                            {{ $allocation->asset?->title }}
                                                        </strong>

                                                        <span class="text-muted">

                                                            کد:
                                                            {{ $allocation->asset?->asset_code ?: '-' }}

                                                            |

                                                            پلاک:
                                                            {{ $allocation->asset?->asset_code ?: 'بدون پلاک' }}

                                                            |

                                                            دسته:
                                                            {{ $allocation->asset?->category?->name ?: '-' }}

                                                        </span>

                                                    </label>

                                                @endforeach

                                            </div>

                                        @endif


                                        <div>

                                            <div class="fw-bold mb-2">
                                                اموال آزاد قابل انتخاب
                                            </div>


                                            @forelse($warehouseAvailableAssets as $asset)

                                                @if(!in_array((int) $asset->id, $currentAssetIds, true))

                                                    <label class="border rounded p-2 d-block mb-2">

                                                        <input
                                                            type="checkbox"
                                                            name="allocations[{{ $item->id }}][]"
                                                            value="{{ $asset->id }}"
                                                        >

                                                        <strong class="me-2">
                                                            {{ $asset->title }}
                                                        </strong>

                                                        <span class="text-muted">

                                                            کد:
                                                            {{ $asset->asset_code ?: '-' }}

                                                            |

                                                            پلاک:
                                                            {{ $asset->asset_code ?: 'بدون پلاک' }}

                                                            |

                                                            سریال:
                                                            {{ $asset->serial_number ?: '-' }}

                                                            |

                                                            دسته:
                                                            {{ $asset->category?->name ?: '-' }}

                                                        </span>

                                                    </label>

                                                @endif

                                            @empty

                                                <div class="alert alert-warning mb-0">

                                                    هیچ دارایی آزاد و قابل تخصیصی در انبار وجود ندارد.

                                                </div>

                                            @endforelse

                                        </div>

                                    @endif

                                </div>

                            @endforeach


                            <button
                                type="submit"
                                class="btn btn-primary"
                                formaction="{{ route('approvals.warehouse-allocations.store', $step) }}"
                                formmethod="POST"
                            >
                                ذخیره و رزرو اموال انتخاب‌شده
                            </button>

                        </div>

                    </div>

                @endif
                {{-- ========================================================= --}}
                {{-- CURRENT STEP                                            --}}
                {{-- ========================================================= --}}

                <div class="card shadow-sm mb-4">

                    <div class="card-header">
                        اطلاعات مرحله جاری
                    </div>


                    <div class="card-body">

                        <div class="row g-3">

                            <div class="col-md-6">

                                <div class="text-muted small">
                                    مرحله
                                </div>

                                <strong>
                                    {{ $step->name }}
                                </strong>

                            </div>


                            <div class="col-md-6">

                                <div class="text-muted small">
                                    کد مرحله
                                </div>

                                <strong dir="ltr">
                                    {{ $step->code }}
                                </strong>

                            </div>


                            <div class="col-md-6">

                                <div class="text-muted small">
                                    زمان فعال‌شدن
                                </div>

                                <strong>
                                    {{ \App\Support\JalaliDate::dateTime($step->activated_at) }}
                                </strong>

                            </div>


                            <div class="col-md-6">

                                <div class="text-muted small">
                                    مهلت
                                </div>

                                <strong>
                                    {{ \App\Support\JalaliDate::dateTime($step->due_at, 'بدون محدودیت') }}
                                </strong>

                            </div>

                        </div>

                    </div>

                </div>


                {{-- ========================================================= --}}
                {{-- ACTION                                                  --}}
                {{-- ========================================================= --}}

                <div class="card shadow-sm">

                    <div class="card-header">
                        تصمیم شما
                    </div>


                    <div class="card-body">

                        <div class="mb-3">

                            <label class="form-label">
                                توضیحات کلی تصمیم
                            </label>

                            <textarea
                                name="comment"
                                class="form-control"
                                rows="4"
                                placeholder="توضیح درباره تصمیم شما..."
                            >{{ old('comment') }}</textarea>

                        </div>


                        @if($warehouseAllocationMode)

                            <div class="alert alert-info">

                                ابتدا اموال واقعی را انتخاب کرده و
                                «ذخیره و رزرو اموال انتخاب‌شده»
                                را بزنید.

                                پس از قطعی شدن انتخاب‌ها،
                                دکمه زیر دارایی‌های انتخابی را
                                برای مدیران تخصصی مربوط ارسال می‌کند.

                            </div>


                            <button
                                type="submit"
                                class="btn btn-success"
                                formaction="{{ route('approvals.warehouse-finalize', $step) }}"
                                formmethod="POST"
                                onclick="return confirm('انتخاب اموال قطعی و برای تأیید تخصصی ارسال شود؟');"
                            >
                                ثبت نهایی انتخاب‌ها و ارسال برای تأیید تخصصی
                            </button>

                        @else

                            @if($step->code === 'REQUESTER-RECEIPT')

                                <div class="alert alert-info mb-3">
                                    <strong>تأیید دریافت نهایی</strong>
                                    <div class="small mt-1">
                                        با تأیید این مرحله، دریافت فیزیکی کالا یا استقرار سازمانی آن را تأیید می‌کنید
                                        و درخواست به‌صورت کامل بسته می‌شود.
                                    </div>
                                </div>

                                <button
                                    type="submit"
                                    name="action"
                                    value="approve"
                                    class="btn btn-success"
                                    onclick="return confirm('دریافت کالا / استقرار سازمانی را تأیید می‌کنید؟');"
                                >
                                    تأیید دریافت و پایان درخواست
                                </button>

                                <div class="text-muted small mt-2">
                                    در صورت مغایرت، آن را ثبت کنید. ثبت مغایرت به‌تنهایی مالکیت یا استقرار دارایی را تغییر نمی‌دهد؛
                                    برگشت به انبار فقط پس از دریافت فیزیکی توسط انبار ثبت خواهد شد.
                                </div>

                                @if(($requesterReceiptAllocations ?? collect())->isNotEmpty())

                                    <div class="card border-danger mt-4">
                                        <div class="card-header text-danger">
                                            اعلام مغایرت تحویل
                                        </div>

                                        <div class="card-body">
                                            <div class="mb-3">
                                                <label class="form-label">
                                                    علت اصلی مغایرت
                                                </label>

                                                <select
                                                    name="reason_code"
                                                    class="form-select"
                                                >
                                                    <option value="">
                                                        انتخاب کنید
                                                    </option>
                                                    <option value="damaged">
                                                        خرابی / آسیب‌دیدگی
                                                    </option>
                                                    <option value="wrong_item">
                                                        کالای اشتباه
                                                    </option>
                                                    <option value="missing_parts">
                                                        کسری قطعات یا متعلقات
                                                    </option>
                                                    <option value="quantity_mismatch">
                                                        مغایرت تعداد
                                                    </option>
                                                    <option value="wrong_organizational_destination">
                                                        مغایرت محل استقرار سازمانی
                                                    </option>
                                                    <option value="other">
                                                        سایر
                                                    </option>
                                                </select>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label">
                                                    دارایی‌های دارای مغایرت
                                                </label>

                                                @foreach($requesterReceiptAllocations as $allocation)
                                                    @php
                                                        $asset = $allocation->asset;
                                                    @endphp

                                                    <div class="border rounded p-3 mb-2">
                                                        <div class="form-check">
                                                            <input
                                                                type="checkbox"
                                                                name="dispute_allocations[]"
                                                                value="{{ $allocation->id }}"
                                                                class="form-check-input"
                                                                id="dispute_allocation_{{ $allocation->id }}"
                                                            >

                                                            <label
                                                                class="form-check-label"
                                                                for="dispute_allocation_{{ $allocation->id }}"
                                                            >
                                                                <strong>
                                                                    {{ $asset?->title ?? 'دارایی' }}
                                                                </strong>

                                                                @if($asset?->asset_code)
                                                                    <span
                                                                        class="text-muted ms-2"
                                                                        dir="ltr"
                                                                    >
                                                                        {{ $asset->asset_code }}
                                                                    </span>
                                                                @endif
                                                            </label>
                                                        </div>

                                                        <div class="row g-2 mt-2">
                                                            <div class="col-md-4">
                                                                <select
                                                                    name="item_issue_type[{{ $allocation->id }}]"
                                                                    class="form-select form-select-sm"
                                                                >
                                                                    <option value="">
                                                                        همان علت اصلی
                                                                    </option>
                                                                    <option value="damaged">خرابی</option>
                                                                    <option value="wrong_item">کالای اشتباه</option>
                                                                    <option value="missing_parts">کسری متعلقات</option>
                                                                    <option value="quantity_mismatch">مغایرت تعداد</option>
                                                                    <option value="wrong_organizational_destination">محل استقرار اشتباه</option>
                                                                    <option value="other">سایر</option>
                                                                </select>
                                                            </div>

                                                            <div class="col-md-8">
                                                                <input
                                                                    type="text"
                                                                    name="item_description[{{ $allocation->id }}]"
                                                                    class="form-control form-control-sm"
                                                                    maxlength="2000"
                                                                    placeholder="توضیح اختصاصی این دارایی (اختیاری)"
                                                                >
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label">
                                                    توضیحات کلی
                                                </label>

                                                <textarea
                                                    name="description"
                                                    class="form-control"
                                                    rows="3"
                                                    maxlength="4000"
                                                    placeholder="شرح مغایرت، خرابی یا مورد مشاهده‌شده"
                                                ></textarea>
                                            </div>

                                            <button
                                                type="submit"
                                                class="btn btn-outline-danger"
                                                formaction="{{ route('delivery-disputes.store', $step) }}"
                                                formmethod="POST"
                                                onclick="return confirm('مغایرت تحویل ثبت و برای بررسی انبار ارسال شود؟');"
                                            >
                                                ثبت مغایرت و ارجاع به انبار
                                            </button>
                                        </div>
                                    </div>

                                @endif

                            @else

                                @if(($transitionOptions ?? []) !== [] && !empty($chosenTransition))

                                    <div class="mb-3">

                                        <label class="form-label">
                                            مسیر بعد از این تأیید
                                        </label>

                                        <div class="form-control bg-light">
                                            {{ $chosenTransition['label'] }}
                                        </div>

                                        <input
                                            type="hidden"
                                            name="transition_key"
                                            value="{{ $chosenTransition['key'] }}"
                                        >

                                        <div class="form-text">
                                            این شاخه توسط یکی از امضاکنندگان قبلی این مرحله انتخاب شده است و برای امضای شما تغییر نمی‌کند.
                                        </div>

                                    </div>

                                @elseif(($transitionOptions ?? []) !== [])

                                    <div class="mb-3">

                                        <label class="form-label" for="transition-key">
                                            مسیر بعد از این تأیید
                                        </label>

                                        <select
                                            id="transition-key"
                                            name="transition_key"
                                            class="form-select"
                                        >
                                            <option value="">
                                                مسیر پیش‌فرض بوم
                                            </option>

                                            @foreach($transitionOptions as $transition)

                                                <option value="{{ $transition['key'] }}">
                                                    {{ $transition['label'] }}
                                                </option>

                                            @endforeach
                                        </select>

                                        <div class="form-text">
                                            شاخه‌ها از اتصال‌های نام‌دار بوم طراحی خوانده می‌شوند.
                                        </div>

                                    </div>

                                @endif


                                @if(($rejectionChoices ?? []) !== [] && count($rejectionChoices) > 1)

                                    <div class="mb-3">

                                        <label class="form-label" for="rejection-action">
                                            در صورت رد، چه اتفاقی بیفتد؟
                                        </label>

                                        <select
                                            id="rejection-action"
                                            name="rejection_action"
                                            class="form-select"
                                        >
                                            @foreach($rejectionChoices as $choice)

                                                <option value="{{ $choice['key'] }}">
                                                    {{ $choice['label'] }}
                                                </option>

                                            @endforeach
                                        </select>

                                        <div class="form-text">
                                            این گزینه‌ها را طراح گردش کاری برای این مرحله انتخاب کرده است.
                                        </div>

                                    </div>

                                @elseif(($rejectionChoices ?? []) !== [])

                                    <input
                                        type="hidden"
                                        name="rejection_action"
                                        value="{{ $rejectionChoices[0]['key'] }}"
                                    >

                                @endif


                                @if(in_array('return_choose', array_column($rejectionChoices ?? [], 'key'), true))

                                    <div class="mb-3">

                                        <label class="form-label" for="return-step-id">
                                            بازگشت به کدام مرحله؟
                                        </label>

                                        <select
                                            id="return-step-id"
                                            name="return_step_id"
                                            class="form-select"
                                        >
                                            @foreach($returnStepOptions ?? [] as $returnOption)

                                                <option value="{{ $returnOption->id }}">
                                                    {{ $returnOption->name }}
                                                </option>

                                            @endforeach
                                        </select>

                                    </div>

                                @endif


                                <div class="d-flex gap-2 flex-wrap">

                                    <button
                                        type="submit"
                                        name="action"
                                        value="approve"
                                        class="btn btn-success"
                                    >
                                        تأیید و ارسال به مرحله بعد
                                    </button>


                                    <button
                                        type="submit"
                                        name="action"
                                        value="reject"
                                        class="btn btn-danger"
                                        onclick="return confirm('از رد این مرحله مطمئن هستید؟');"
                                    >
                                        رد درخواست
                                    </button>

                                </div>

                            @endif

                        @endif

                    </div>

                </div>

            </div>


            {{-- ============================================================= --}}
            {{-- SIDEBAR                                                       --}}
            {{-- ============================================================= --}}

            <div class="col-lg-4">

                <div class="card shadow-sm">

                    <div class="card-header">
                        روند گردش کاری
                    </div>


                    <div class="card-body">

                        @foreach($step->instance->steps as $runtimeStep)

                            <div class="border rounded p-3 mb-2">

                                <div class="d-flex justify-content-between">

                                    <strong>
                                        {{ $runtimeStep->name }}
                                    </strong>


                                    @if($runtimeStep->status === 'approved')

                                        <span class="badge bg-success">
                                            تأیید شده
                                        </span>

                                    @elseif($runtimeStep->status === 'pending')

                                        <span class="badge bg-warning text-dark">
                                            جاری
                                        </span>

                                    @elseif($runtimeStep->status === 'skipped')

                                        <span class="badge bg-secondary" title="این شاخه انتخاب نشد و مرحله اجرا نشد">
                                            اجرا نشد
                                        </span>

                                    @elseif($runtimeStep->status === 'rejected')

                                        <span class="badge bg-danger">
                                            رد شده
                                        </span>

                                    @else

                                        <span class="badge bg-light text-dark">
                                            در انتظار
                                        </span>

                                    @endif

                                </div>


                                <div class="small text-muted mt-2">
                                    ترتیب:
                                    {{ $runtimeStep->sort_order }}
                                </div>

                            </div>

                        @endforeach

                    </div>

                </div>


                <div class="card shadow-sm mt-4">

                    <div class="card-header">
                        تاریخچه اقدامات
                    </div>


                    <div class="card-body">

                        @forelse($step->instance->actions as $action)

                            <div class="border-bottom pb-2 mb-3">

                                <strong>
                                    {{ $actionLabels[$action->action] ?? $action->action }}
                                </strong>

                                <div class="small text-muted mt-1">
                                    {{ \App\Support\JalaliDate::dateTime($action->acted_at) }}
                                </div>


                                @if($action->comment)

                                    <div class="small mt-2">
                                        {{ $action->comment }}
                                    </div>

                                @endif

                            </div>

                        @empty

                            <div class="text-muted">
                                هنوز اقدامی ثبت نشده است.
                            </div>

                        @endforelse

                    </div>

                </div>

            </div>

        </div>

    </form>

</div>

@endsection