@extends('layouts.app')

@section('title', 'پنل کاری شما')

@section('content')

<div class="container py-2">

    <x-page-header
        eyebrow="فضای کاری من"
        :title="'پنل کاری '.auth()->user()->name"
        :subtitle="'اموال و کارهای مرتبط با مسئولیت شما در '.$company->name"
    >
        <x-slot:actions>
            <a class="btn btn-primary" href="{{ route('task-center.index') }}">
                <i class="bi bi-check2-square" aria-hidden="true"></i>
                کارهای من
            </a>

            @if(auth()->user()->hasPermission('inventory_requests.create'))
                <a class="btn btn-outline-primary" href="{{ route('inventory-requests.create') }}">
                    <i class="bi bi-box-arrow-in-down" aria-hidden="true"></i>
                    درخواست کالا
                </a>
            @endif

            <a class="btn btn-outline-secondary" href="{{ route('assets.index') }}">
                <i class="bi bi-box-seam" aria-hidden="true"></i>
                اموال در دسترسی من
            </a>
        </x-slot:actions>
    </x-page-header>


    <div class="card">

        <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">

            <span>
                اموال در اختیار شما{{ app(\App\Services\RoleAccessService::class)->scope(auth()->user()) === 'department' ? ' و واحد شما' : '' }}
            </span>

            <span class="text-muted small">
                {{ $assets->total() }} مورد
            </span>

        </div>

        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead>
                        <tr>
                            <th>دارایی</th>
                            <th>کد اموال</th>
                            <th>دسته</th>
                            <th>محل</th>
                            <th class="text-end">مشاهده</th>
                        </tr>
                    </thead>

                    <tbody>

                        @forelse($assets as $asset)

                            <tr>
                                <td class="fw-semibold">{{ $asset->title }}</td>
                                <td><span class="text-muted">{{ $asset->asset_code ?: '—' }}</span></td>
                                <td>{{ $asset->category?->name ?: '—' }}</td>
                                <td>{{ $asset->currentLocation?->name ?: $asset->currentSite?->name ?: '—' }}</td>
                                <td class="text-end">
                                    <a href="{{ route('assets.show', $asset) }}" class="btn btn-sm btn-outline-primary">
                                        جزئیات
                                    </a>
                                </td>
                            </tr>

                        @empty

                            <tr>
                                <td colspan="5">
                                    <div class="app-empty-state">
                                        <i class="bi bi-inbox" aria-hidden="true"></i>
                                        دارایی‌ای در محدودهٔ دسترسی شما ثبت نشده است.
                                    </div>
                                </td>
                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

        </div>

        @if($assets->hasPages())
            <div class="card-footer">
                {{ $assets->links() }}
            </div>
        @endif

    </div>

</div>

@endsection
