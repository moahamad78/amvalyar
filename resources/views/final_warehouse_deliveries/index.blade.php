@extends('layouts.app')

@section('title', 'تحویل نهایی انبار')

@section('content')

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <h2 class="mb-1">
                تحویل نهایی انبار
            </h2>

            <div class="text-muted">
                درخواست‌هایی که پس از تأییدهای لازم و تأیید جمعدار اموال برای چاپ پلاک و تحویل نهایی به انبار برگشته‌اند
            </div>
        </div>

        <div class="d-flex gap-2">
            <a
                href="{{ route('final-warehouse-deliveries.history') }}"
                class="btn btn-outline-primary"
            >
                تاریخچهٔ تحویل‌های تکمیل‌شده
            </a>

            <a
                href="{{ route('approvals.index') }}"
                class="btn btn-outline-secondary"
            >
                بازگشت
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
    @endif

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">

                <thead class="table-light">
                    <tr>
                        <th>شماره درخواست</th>
                        <th>درخواست‌کننده</th>
                        <th>نوع مقصد</th>
                        <th>مقصد نهایی</th>
                        <th>تعداد اموال</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>

                <tbody>
                @forelse($rows as $row)
                    @php
                        $requestRow = $row['request'];

                        $isOrganization =
                            ($requestRow->delivery_target_type ?? 'employee')
                            ===
                            'organization';

                        $targetParts = $isOrganization
                            ? collect([
                                $requestRow->targetSite?->name,
                                $requestRow->targetDepartment?->name,
                                $requestRow->targetLocation?->name,
                            ])->filter()->values()
                            : collect([
                                $requestRow->requesterEmployee?->display_name
                                    ?? $requestRow->requesterUser?->name
                            ])->filter()->values();
                    @endphp

                    <tr>
                        <td>
                            <strong dir="ltr">
                                {{ $requestRow->request_number }}
                            </strong>
                        </td>

                        <td>
                            {{ $requestRow->requesterEmployee?->display_name
                                ?? $requestRow->requesterUser?->name
                                ?? '-' }}
                        </td>

                        <td>
                            @if($isOrganization)
                                <span class="badge bg-info text-dark">
                                    مال سازمانی
                                </span>
                            @else
                                <span class="badge bg-primary">
                                    تحویل به شخص
                                </span>
                            @endif
                        </td>

                        <td>
                            {{ $targetParts->isNotEmpty()
                                ? $targetParts->implode(' / ')
                                : '-' }}
                        </td>

                        <td>
                            <span class="badge bg-primary">
                                {{ $row['asset_count'] }}
                                قلم
                            </span>
                        </td>

                        <td>
                            <span class="badge bg-warning text-dark">
                                آماده چاپ و تحویل
                            </span>
                        </td>

                        <td>
                            <a
                                href="{{ route(
                                    'final-warehouse-deliveries.show',
                                    $row['step']
                                ) }}"
                                class="btn btn-sm btn-primary"
                            >
                                مشاهده، چاپ پلاک و تحویل
                            </a>
                        </td>
                    </tr>

                @empty
                    <tr>
                        <td
                            colspan="7"
                            class="text-center text-muted py-5"
                        >
                            هیچ درخواستی در انتظار تحویل نهایی نیست.
                        </td>
                    </tr>
                @endforelse
                </tbody>

            </table>
        </div>
    </div>

</div>

@endsection