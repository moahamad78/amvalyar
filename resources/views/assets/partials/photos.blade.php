@php
    $photos = $asset->relationLoaded('photos')
        ? $asset->photos
        : $asset->photos()->get();

    $canManagePhotos = auth()->user()
        && (
            auth()->user()->isSuperAdmin()
            || auth()->user()->hasPermission('assets.edit')
        );
@endphp

<div class="card mb-4">

    <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">

        <div>
            <span>
                <i class="bi bi-images" aria-hidden="true"></i>
                تصاویر دارایی
            </span>
            <div class="small fw-normal text-muted">
                {{ $photos->count() }} تصویر
            </div>
        </div>

        @if($canManagePhotos)
            <form
                method="POST"
                action="{{ route('assets.photos.store', $asset) }}"
                enctype="multipart/form-data"
                class="asset-photo-upload"
            >
                @csrf
                <input
                    type="file"
                    name="photos[]"
                    class="form-control form-control-sm"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    required
                    aria-label="انتخاب تصاویر دارایی"
                >
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                    افزودن تصویر
                </button>
            </form>
        @endif

    </div>

    <div class="card-body">

        @if($photos->isEmpty())

            <div class="app-empty-state">
                <i class="bi bi-images" aria-hidden="true"></i>
                هنوز تصویری برای این دارایی بارگذاری نشده است.
            </div>

        @else

            <div class="asset-gallery">

                @foreach($photos as $photo)

                    <figure class="asset-photo">

                        <a
                            class="asset-photo-media"
                            href="{{ $photo->displayUrl() }}"
                            target="_blank"
                            rel="noopener"
                        >
                            <img
                                src="{{ $photo->displayUrl() }}"
                                alt="{{ $photo->caption ?: 'تصویر دارایی' }}"
                                loading="lazy"
                            >
                        </a>

                        @if($photo->is_primary)
                            <span class="badge text-bg-success asset-photo-badge">
                                <i class="bi bi-star-fill" aria-hidden="true"></i>
                                عکس اصلی
                            </span>
                        @endif

                        <figcaption class="asset-photo-body">

                            <div class="asset-photo-meta">
                                <span>{{ \App\Support\JalaliDate::dateTime($photo->created_at) }}</span>

                                @if($photo->caption)
                                    <span class="asset-photo-caption">{{ $photo->caption }}</span>
                                @endif
                            </div>

                            @if($canManagePhotos)

                                <form
                                    method="POST"
                                    action="{{ route('assets.photos.update', [$asset, $photo]) }}"
                                    class="asset-photo-caption-form"
                                >
                                    @csrf
                                    @method('PATCH')

                                    <input
                                        type="text"
                                        name="caption"
                                        value="{{ $photo->caption }}"
                                        maxlength="255"
                                        class="form-control form-control-sm"
                                        placeholder="عنوان تصویر"
                                        aria-label="عنوان تصویر"
                                    >
                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                        ذخیره
                                    </button>
                                </form>

                                <div class="asset-photo-actions">

                                    @unless($photo->is_primary)
                                        <form
                                            method="POST"
                                            action="{{ route('assets.photos.update', [$asset, $photo]) }}"
                                        >
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_primary" value="1">
                                            <button type="submit" class="btn btn-sm btn-outline-success">
                                                <i class="bi bi-star" aria-hidden="true"></i>
                                                عکس اصلی
                                            </button>
                                        </form>
                                    @endunless

                                    <form
                                        method="POST"
                                        action="{{ route('assets.photos.destroy', [$asset, $photo]) }}"
                                        onsubmit="return confirm('این تصویر حذف شود؟');"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                            حذف
                                        </button>
                                    </form>

                                </div>

                            @endif

                        </figcaption>

                    </figure>

                @endforeach

            </div>

        @endif

    </div>

</div>
