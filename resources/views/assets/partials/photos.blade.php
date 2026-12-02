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

<div class="card border-0 shadow-sm mb-4">

    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">

        <div>
            <strong>تصاویر دارایی</strong>
            <div class="small text-muted">
                {{ $photos->count() }} تصویر
            </div>
        </div>

        @if($canManagePhotos)
            <form
                method="POST"
                action="{{ route('assets.photos.store', $asset) }}"
                enctype="multipart/form-data"
                class="d-flex gap-2 flex-wrap"
            >
                @csrf
                <input
                    type="file"
                    name="photos[]"
                    class="form-control form-control-sm"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    required
                >
                <button type="submit" class="btn btn-sm btn-outline-primary">
                    افزودن تصویر
                </button>
            </form>
        @endif

    </div>

    <div class="card-body">

        @if($photos->isEmpty())

            <div class="text-muted">
                هنوز تصویری برای این دارایی بارگذاری نشده است.
            </div>

        @else

            <div class="row g-3">

                @foreach($photos as $photo)

                    <div class="col-12 col-sm-6 col-lg-3">

                        <div class="border rounded p-2 h-100 d-flex flex-column">

                            <a
                                href="{{ $photo->displayUrl() }}"
                                target="_blank"
                                rel="noopener"
                            >
                                <img
                                    src="{{ $photo->displayUrl() }}"
                                    alt="{{ $photo->caption ?: 'تصویر دارایی' }}"
                                    class="w-100"
                                    style="
                                        height:160px;
                                        object-fit:cover;
                                        border-radius:6px;
                                    "
                                >
                            </a>

                            <div class="d-flex justify-content-between align-items-center mt-2">

                                <span class="badge text-bg-{{ $photo->is_primary ? 'success' : 'secondary' }}">
                                    {{ $photo->is_primary ? 'عکس اصلی' : 'تصویر' }}
                                </span>

                                <span class="small text-muted">
                                    {{ \App\Support\JalaliDate::dateTime($photo->created_at) }}
                                </span>

                            </div>

                            @if($photo->caption)
                                <div class="small mt-1">
                                    {{ $photo->caption }}
                                </div>
                            @endif

                            @if($canManagePhotos)

                                <div class="mt-2 d-flex flex-column gap-2">

                                    <form
                                        method="POST"
                                        action="{{ route('assets.photos.update', [$asset, $photo]) }}"
                                    >
                                        @csrf
                                        @method('PATCH')

                                        <div class="input-group input-group-sm">
                                            <input
                                                type="text"
                                                name="caption"
                                                value="{{ $photo->caption }}"
                                                maxlength="255"
                                                class="form-control"
                                                placeholder="عنوان تصویر"
                                                aria-label="عنوان تصویر"
                                            >
                                            <button type="submit" class="btn btn-outline-primary">
                                                ذخیره
                                            </button>
                                        </div>
                                    </form>

                                    <div class="d-flex gap-2">

                                        @unless($photo->is_primary)
                                            <form
                                                method="POST"
                                                action="{{ route('assets.photos.update', [$asset, $photo]) }}"
                                            >
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="is_primary" value="1">
                                                <button type="submit" class="btn btn-sm btn-outline-success">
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
                                                حذف
                                            </button>
                                        </form>

                                    </div>

                                </div>

                            @endif

                        </div>

                    </div>

                @endforeach

            </div>

        @endif

    </div>

</div>
