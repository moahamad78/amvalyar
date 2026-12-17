@extends('layouts.app')

@section('title', 'تأییدهای من')

@section('content')

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>

            <h2 class="mb-1">
                کارتابل تأییدهای من
            </h2>

            <div class="text-muted">
                درخواست‌هایی که اکنون در انتظار اقدام شما هستند
            </div>

        </div>


        <div class="d-flex gap-2 flex-wrap">
            <a
                href="{{ route('delivery-disputes.index') }}"
                class="btn btn-outline-danger"
            >
                مغایرت‌های تحویل
            </a>

            <a
                href="{{ route('specialist-approvals.index') }}"
                class="btn btn-outline-primary"
            >
                تأییدهای تخصصی من
            </a>
        </div>

    </div>


    @if(session('success'))

        <div class="alert alert-success">
            {{ session('success') }}
        </div>

    @endif


    <div class="card shadow-sm">

        <div class="table-responsive">

            <table class="table table-hover align-middle mb-0">

                <thead>

                    <tr>

                        <th>فرآیند</th>
                        <th>مرحله</th>
                        <th>درخواست‌کننده</th>
                        <th>فعال‌شده</th>
                        <th>مهلت</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>

                    </tr>

                </thead>


                <tbody>

                @forelse($steps as $step)

                    <tr>

                        <td>

                            <strong>
                                {{ $step->instance?->workflow_name ?? '-' }}
                            </strong>

                            <div class="small text-muted">
                                {{ $step->instance?->workflow_code }}
                            </div>

                        </td>


                        <td>

                            {{ $step->name }}

                            <div class="small text-muted" dir="ltr">
                                {{ $step->code }}
                            </div>

                        </td>


                        <td>

                            {{ $step->instance?->requesterEmployee?->display_name ?? '-' }}

                        </td>


                        <td>

                            {{ \App\Support\JalaliDate::dateTime($step->activated_at) }}

                        </td>


                        <td>

                            @if($step->due_at)

                                {{ \App\Support\JalaliDate::dateTime($step->due_at) }}

                            @else

                                بدون محدودیت

                            @endif

                        </td>


                        <td>

                            @if(in_array($step->approval_mode, ['role_queue', 'role_all'], true))

                                @if($step->claimed_by_user_id !== null)

                                    <span class="badge bg-info text-dark">
                                        @if((int) $step->claimed_by_user_id === (int) auth()->id())
                                            در دست بررسی شما
                                        @else
                                            در دست بررسی توسط {{ $step->claimedByUser?->name ?? '—' }}
                                        @endif
                                    </span>

                                @else

                                    <span class="badge bg-secondary">
                                        در صف نقش شما
                                    </span>

                                @endif

                            @else

                                <span class="badge bg-warning text-dark">
                                    در انتظار تأیید
                                </span>

                            @endif

                        </td>


                        <td>

                            <a
                                href="{{ route('approvals.show', $step) }}"
                                class="btn btn-sm btn-primary"
                            >
                                بررسی
                            </a>

                        </td>

                    </tr>

                @empty

                    <tr>

                        <td
                            colspan="7"
                            class="text-center text-muted py-5"
                        >
                            موردی برای تأیید شما وجود ندارد.
                        </td>

                    </tr>

                @endforelse

                </tbody>

            </table>

        </div>


        @if($steps->hasPages())

            <div class="card-footer">
                {{ $steps->links() }}
            </div>

        @endif

    </div>

</div>

@endsection