@php
    $activeTab = $active ?? 'assets';
    $tabs = [
        ['key' => 'assets', 'label' => 'گزارش جامع اموال', 'icon' => 'box-seam', 'route' => 'reports.index'],
        ['key' => 'depreciation', 'label' => 'گزارش استهلاک', 'icon' => 'calculator', 'route' => 'reports.depreciation', 'financial' => true],
        ['key' => 'repairs', 'label' => 'گزارش تعمیر و نگهداری', 'icon' => 'wrench-adjustable', 'route' => 'reports.repairs', 'financial' => true],
        ['key' => 'charts', 'label' => 'نمودارهای من', 'icon' => 'pie-chart', 'route' => 'workspace.charts'],
    ];
    $showFinancial = $canViewFinancial ?? false;
@endphp

<ul class="nav nav-pills flex-wrap gap-2 mb-4 report-tabs" role="tablist">
    @foreach($tabs as $tab)
        @if(($tab['financial'] ?? false) && ! $showFinancial)
            @continue
        @endif
        @if(\Illuminate\Support\Facades\Route::has($tab['route']))
            <li class="nav-item" role="presentation">
                <a href="{{ route($tab['route']) }}"
                   @class(['nav-link d-flex align-items-center gap-2', 'active' => $activeTab === $tab['key']])
                   @if($activeTab === $tab['key']) aria-current="page" @endif>
                    <i class="bi bi-{{ $tab['icon'] }}" aria-hidden="true"></i>
                    {{ $tab['label'] }}
                </a>
            </li>
        @endif
    @endforeach
</ul>
