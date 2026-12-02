@props([
    'title',
    'subtitle' => null,
    'eyebrow' => null,
])

<div {{ $attributes->class(['app-page-header']) }}>

    <div class="app-page-header-main">

        @if($eyebrow)
            <div class="app-page-eyebrow">
                <i class="bi bi-record-circle" aria-hidden="true"></i>
                {{ $eyebrow }}
            </div>
        @endif

        <h1 class="app-page-title">{{ $title }}</h1>

        @if($subtitle)
            <p class="app-page-subtitle">{{ $subtitle }}</p>
        @endif

    </div>

    @isset($actions)
        <div class="app-page-actions">
            {{ $actions }}
        </div>
    @endisset

</div>
