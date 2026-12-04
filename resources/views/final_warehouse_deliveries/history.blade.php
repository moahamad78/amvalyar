@extends('layouts.app')

@section('title', 'تاریخچهٔ تحویل‌های تکمیل‌شده')

@section('content')

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <h2 class="mb-1">
                تاریخچهٔ تحویل‌های تکمیل‌شده
            </h2>

            <div class="text-muted">
                تحویل‌هایی که با تأیید شما ثبت و بسته شده‌اند. این سابقه فقط‌خواندنی است و قابل ویرایش نیست.
            </div>
        </div>

        <a
            href="{{ route('final-warehouse-deliveries.index') }}"
            class="btn btn-outline-secondary"
        >
            بازگشت به صف تحویل
        </a>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">

                <thead class="table-light">
                    <tr>
                        <th>شماره درخواست</th>
                        <th>تحویل‌گیرنده</th>
                        <th>تعداد اموال</th>
                        <th>تاریخ تحویل</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>

                <tbody>
                @forelse($rows as $row)
                    @php
                        $requestRow = $row['request'];

                        $recipient =
                            ($requestRow->delivery_target_type ?? 'employee')
                            ===
                            'organization'
                                ? collect([
                                    $requestRow->targetSite?->name,
                                    $requestRow->targetDepartment?->name,
                                    $requestRow->targetLocation?->name,
                                ])->filter()->implode(' / ')
                                : (
                                    $requestRow->requesterEmployee?->display_name
                                    ?? $requestRow->requesterUser?->name
                                    ?? '-'
                                );
                    @endphp

                    <tr>
                        <td>
                            <strong dir="ltr">
                                {{ $requestRow->request_number }}
                            </strong>
                        </td>

                        <td>
                            {{ $recipient !== '' ? $recipient : '-' }}
                        </td>

                        <td>
                            <span class="badge bg-primary">
                                {{ $row['asset_count'] }} قلم
                            </span>
                        </td>

                        <td>
                            {{ \App\Support\JalaliDate::dateTime($row['step']->acted_at) }}
                        </td>

                        <td>
                            <span class="badge bg-success">
                                تحویل‌شده
                            </span>
                        </td>

                        <td>
                            <a
                                href="{{ route('final-warehouse-deliveries.receipt', $row['step']) }}"
                                class="btn btn-sm btn-outline-primary"
                            >
                                مشاهده و چاپ رسید
                            </a>
                        </td>
                    </tr>

                @empty
                    <tr>
                        <td
                            colspan="6"
                            class="text-center text-muted py-5"
                        >
                            هنوز تحویل تکمیل‌شده‌ای برای شما ثبت نشده است.
                        </td>
                    </tr>
                @endforelse
                </tbody>

            </table>
        </div>
    </div>

</div>

@endsection
