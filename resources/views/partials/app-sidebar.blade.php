@php
    $sidebarGroups = app(\App\Services\NavigationService::class)->forUser($currentUser);

    $canSeeOperationalAlerts = $currentUser->hasPermission('operational_alerts.view')
        && app(\App\Services\RoleAccessService::class)->scope($currentUser) !== 'self'
        && \Illuminate\Support\Facades\Route::has('operational-alerts.index');

    $operationalAlertCount = $canSeeOperationalAlerts
        ? app(\App\Services\OperationalAlertService::class)->countFor($currentUser)
        : 0;

    $groupIcons = [
        'کارهای من' => 'check2-square',
        'درخواست‌ها و عملیات' => 'inbox',
        'کارتابل من' => 'clipboard-check',
        'اموال' => 'box-seam',
        'ساختار سازمانی' => 'diagram-3',
        'مدیریت' => 'sliders2',
        'گزارش و تنظیمات شخصی' => 'graph-up-arrow',
    ];

    $itemIcons = [
        'task-center.index' => 'check2-square',
        'inventory-requests.index' => 'box-arrow-in-down',
        'stocktakes.index' => 'clipboard-data',
        'asset-movement-requests.index' => 'arrow-left-right',
        'approvals.index' => 'clipboard-check',
        'specialist-approvals.index' => 'person-gear',
        'warehouse-recoveries.index' => 'arrow-counterclockwise',
        'final-warehouse-deliveries.index' => 'truck',
        'asset-manager-requests.index' => 'person-check',
        'assets.index' => 'box-seam',
        'assets.financial.index' => 'cash-coin',
        'assets.depreciation.index' => 'calculator',
        'warehouse-inventory.index' => 'boxes',
        'warehouse-accesses.index' => 'key',
        'asset-scanner.index' => 'upc-scan',
        'organizational-assets.index' => 'building',
        'asset-repairs.index' => 'tools',
        'asset-transactions.index' => 'arrow-left-right',
        'asset-completeness.index' => 'clipboard2-check',
        'asset-reference.index' => 'tags',
        'asset-settings.code.index' => 'hash',
        'asset-settings.plate-templates.index' => 'card-heading',
        'bulk-import.index' => 'cloud-arrow-up',
        'initial-setup.index' => 'rocket-takeoff',
        'employees.index' => 'people',
        'sites.index' => 'geo-alt',
        'departments.index' => 'diagram-2',
        'locations.index' => 'pin-map',
        'companies.index' => 'buildings',
        'company-storage-profiles.index' => 'hdd',
        'users.index' => 'person-badge',
        'roles.index' => 'shield-lock',
        'workflows.index' => 'diagram-3',
        'reports.index' => 'bar-chart-line',
        'reports.depreciation' => 'calculator',
        'reports.repairs' => 'wrench-adjustable',
        'workspace.charts' => 'pie-chart',
        'workspace.history' => 'clock-history',
        'workspace.preferences' => 'palette',
    ];

    $iconFor = static fn (string $icon): string => 'bi bi-'.$icon;
@endphp

<aside
    id="appSidebar"
    class="app-sidebar"
    aria-label="منوی اصلی"
>

    <div class="app-sidebar-brand">

        <a href="{{ route('dashboard') }}" class="app-sidebar-brand-link">

            <span class="app-sidebar-logo">
                <img
                    src="{{ asset($brandLogo ?: 'branding/amvalyar-mark-original.svg') }}"
                    alt="{{ $brandCompany?->name ?? 'اموال‌یار' }}"
                >
            </span>

            <span class="app-sidebar-brand-text">
                <strong>{{ $brandCompany?->name ?? 'اموال‌یار' }}</strong>
                <small>مدیریت یکپارچهٔ اموال</small>
            </span>

        </a>

        <button
            type="button"
            class="app-sidebar-close"
            id="sidebarMobileClose"
            aria-label="بستن منو"
        >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>

        <button
            type="button"
            class="app-sidebar-collapse"
            id="sidebarCollapseToggle"
            aria-label="جمع کردن منو"
            title="جمع کردن منو"
        >
            <i class="bi bi-chevron-double-right" aria-hidden="true"></i>
        </button>

    </div>


    <div class="app-sidebar-search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
            id="sidebarSearch"
            type="search"
            placeholder="جست‌وجوی منو…"
            aria-label="جست‌وجوی منو"
            autocomplete="off"
        >
    </div>


    <nav class="app-sidebar-nav">

        <a
            href="{{ route('dashboard') }}"
            @class([
                'app-nav-item',
                'is-active' => request()->routeIs('dashboard'),
            ])
            @if(request()->routeIs('dashboard')) aria-current="page" @endif
        >
            <span class="app-nav-icon"><i class="{{ $iconFor('grid-1x2') }}" aria-hidden="true"></i></span>
            <span class="app-nav-text">داشبورد</span>
        </a>


        @if($canSeeOperationalAlerts)

            <a
                href="{{ route('operational-alerts.index') }}"
                @class([
                    'app-nav-item',
                    'app-nav-alert' => true,
                    'is-active' => request()->routeIs('operational-alerts.*'),
                ])
            >
                <span class="app-nav-icon"><i class="{{ $iconFor('exclamation-triangle') }}" aria-hidden="true"></i></span>
                <span class="app-nav-text">هشدارهای عملیاتی</span>

                @if($operationalAlertCount > 0)
                    <span class="app-nav-badge">{{ $operationalAlertCount }}</span>
                @endif
            </a>

        @endif


        @if($currentUser->hasPermission('asset_types.manage') && \Illuminate\Support\Facades\Route::has('asset-settings.code.index'))

            <a
                href="{{ route('asset-settings.code.index') }}"
                @class([
                    'app-nav-item',
                    'is-active' => request()->routeIs('asset-settings.code*'),
                ])
            >
                <span class="app-nav-icon"><i class="{{ $iconFor('hash') }}" aria-hidden="true"></i></span>
                <span class="app-nav-text">تنظیمات کد اموال</span>
            </a>

        @endif


        @if($currentUser->isSuperAdmin() && \Illuminate\Support\Facades\Route::has('support-tickets.index'))

            <a
                href="{{ route('support-tickets.index') }}"
                @class([
                    'app-nav-item',
                    'is-active' => request()->routeIs('support-tickets.*'),
                ])
            >
                <span class="app-nav-icon"><i class="{{ $iconFor('life-preserver') }}" aria-hidden="true"></i></span>
                <span class="app-nav-text">فروش و پشتیبانی</span>

                @php
                    $newSupportTickets = \App\Models\SupportTicket::query()
                        ->where('status', 'new')
                        ->count();
                @endphp

                @if($newSupportTickets > 0)
                    <span class="app-nav-badge">{{ $newSupportTickets }}</span>
                @endif
            </a>

        @endif


        @foreach($sidebarGroups as $group)

            @php
                $groupHasActiveItem = collect($group['items'])->contains(
                    fn ($item) => request()->routeIs($item['active'])
                );

                $groupId = 'sidebar-group-'.($group['key'] ?? 'g'.$loop->index);
                $groupIcon = $groupIcons[$group['label']] ?? 'folder2-open';
            @endphp

            <section
                @class([
                    'app-nav-group',
                    'is-open' => $groupHasActiveItem,
                ])
                data-sidebar-group
            >

                <button
                    type="button"
                    class="app-nav-group-toggle"
                    data-sidebar-toggle
                    aria-expanded="{{ $groupHasActiveItem ? 'true' : 'false' }}"
                    aria-controls="{{ $groupId }}"
                    title="{{ $group['label'] }}"
                >
                    <span class="app-nav-icon"><i class="{{ $iconFor($groupIcon) }}" aria-hidden="true"></i></span>
                    <span class="app-nav-text">{{ $group['label'] }}</span>
                    <i class="bi bi-chevron-down app-nav-chevron" aria-hidden="true"></i>
                </button>


                <div id="{{ $groupId }}" class="app-nav-items">

                    @foreach($group['items'] as $item)

                        <a
                            href="{{ route($item['route']) }}"
                            @class([
                                'app-nav-item',
                                'is-active' => request()->routeIs($item['active']),
                            ])
                        >
                            <span class="app-nav-icon">
                                <i class="{{ $iconFor($itemIcons[$item['route']] ?? 'dot') }}" aria-hidden="true"></i>
                            </span>

                            <span class="app-nav-text">{{ $item['label'] }}</span>

                            @if(isset($item['badge']) && $item['badge'] !== null && $item['badge'] > 0)
                                <span class="app-nav-badge">{{ $item['badge'] }}</span>
                            @endif
                        </a>

                    @endforeach

                </div>

            </section>

        @endforeach

    </nav>


    <div class="app-sidebar-footer">

        @if(\Illuminate\Support\Facades\Route::has('workspace.preferences'))
            <a href="{{ route('workspace.preferences') }}">
                <i class="bi bi-palette" aria-hidden="true"></i>
                <span>ظاهر شخصی</span>
            </a>
        @endif

        <a href="{{ route('dashboard') }}">
            <i class="bi bi-house-door" aria-hidden="true"></i>
            <span>خانه</span>
        </a>

    </div>

</aside>


<div
    id="appSidebarOverlay"
    class="app-sidebar-overlay"
></div>
