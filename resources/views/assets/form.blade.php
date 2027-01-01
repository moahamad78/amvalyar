<div class="asset-form">

    <section class="asset-form-section mb-3">

        <h2>
            <i class="bi bi-geo-alt" aria-hidden="true"></i>
            مکان و شناسه
        </h2>

        <p>انبار سایت، کد انبار و کد دائمی دارایی.</p>

        <div class="row">

            <div class="col-md-6 mb-3">

                @if(!isset($asset))
                    <label class="form-label" for="warehouse_site_id">انبار سایت <span class="text-danger">*</span></label>
                    <select
                        id="warehouse_site_id"
                        name="warehouse_site_id"
                        class="form-select @error('warehouse_site_id') is-invalid @enderror"
                        required
                        @disabled($sites->isEmpty())
                    >
                        <option value="">{{ $sites->isEmpty() ? 'هیچ انبار مجازی در دسترس نیست' : 'انتخاب انبار سایت' }}</option>
                        @foreach($sites as $site)
                            <option value="{{ $site->id }}" @selected((string) old('warehouse_site_id') === (string) $site->id)>{{ $site->name }}{{ $site->code ? ' — '.$site->code : '' }}</option>
                        @endforeach
                    </select>
                    @error('warehouse_site_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    @error('warehouse_site')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                    <div class="form-text">هر سایت دقیقاً یک انبار دارایی ثابت دارد. فقط سایت‌هایی که دسترسی «دریافت» دارید نمایش داده می‌شوند و انتقال میان سایت‌ها فقط از مسیر گردش اموال انجام می‌شود.</div>
                @elseif($asset->status === 'warehouse')
                    <label class="form-label">انبار فعلی</label>
                    <input class="form-control bg-body-tertiary" value="{{ $asset->currentSite?->name ?? 'نیازمند تعیین در راه‌اندازی اولیه' }}" readonly>
                    <div class="form-text">برای تغییر سایت انبار از گردش اموال استفاده کنید.</div>
                @endif

            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label" for="inventory_code">کد انبار</label>
                <input
                    id="inventory_code"
                    type="text"
                    name="inventory_code"
                    class="form-control @error('inventory_code') is-invalid @enderror"
                    value="{{ old('inventory_code', $asset->inventory_code ?? '') }}"
                    maxlength="100"
                    placeholder="کد داخلی انبار (اختیاری)"
                >
                @error('inventory_code')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                <div class="form-text">کد داخلی و یکتای انبار در همین شرکت؛ در صورت خالی‌بودن بعداً تکمیل می‌شود.</div>
            </div>

            <div class="col-12 col-md-6 mb-3">
                <label for="asset_code_preview" class="form-label">کد دارایی</label>

                <input
                    id="asset_code_preview"
                    type="text"
                    class="form-control bg-body-tertiary"
                    value="{{ isset($asset) && $asset->asset_code ? $asset->asset_code : 'پس از تکمیل و تأیید پرونده صادر می‌شود' }}"
                    title="{{ isset($asset) && $asset->asset_code ? $asset->asset_code : 'کد دائمی پس از تکمیل اطلاعات و تأیید جمعدار اموال، براساس سیاست کدگذاری سازمان صادر می‌شود.' }}"
                    @unless(isset($asset) && $asset->asset_code) aria-describedby="asset_code_help" @endunless
                    readonly
                >

                @unless(isset($asset) && $asset->asset_code)
                    <div id="asset_code_help" class="form-text">
                        کد دائمی پس از تکمیل پرونده و تأیید جمعدار اموال صادر می‌شود.
                    </div>
                @endunless
            </div>

        </div>

    </section>


    <section class="asset-form-section mb-3">

        <h2>
            <i class="bi bi-card-text" aria-hidden="true"></i>
            اطلاعات پایه
        </h2>

        <p>عنوان، دسته‌بندی و نوع دارایی.</p>

        <div class="row">

            <div class="col-md-6 mb-3">
                <label class="form-label" for="title">عنوان دارایی <span class="text-danger">*</span></label>
                <input
                    id="title"
                    type="text"
                    name="title"
                    class="form-control @error('title') is-invalid @enderror"
                    value="{{ old('title', $asset->title ?? '') }}"
                    maxlength="255"
                    placeholder="مثال: لپ‌تاپ اداری Dell Latitude"
                    required
                >
                @error('title')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label" for="asset_category_id">دسته‌بندی <span class="text-danger">*</span></label>
                <select id="asset_category_id" name="asset_category_id" class="form-select @error('asset_category_id') is-invalid @enderror" required>
                    <option value="">انتخاب کنید</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('asset_category_id', $asset->asset_category_id ?? '') === (string) $category->id)>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>
                @error('asset_category_id')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label" for="asset_type_id">نوع دارایی <span class="text-danger">*</span></label>
                <select id="asset_type_id" name="asset_type_id" class="form-select @error('asset_type_id') is-invalid @enderror" required>
                    <option value="">ابتدا دسته‌بندی را انتخاب کنید</option>
                    @foreach($types as $type)
                        <option value="{{ $type->id }}" data-category-id="{{ $type->asset_category_id }}" @selected((string) old('asset_type_id', $asset->asset_type_id ?? '') === (string) $type->id)>
                            {{ $type->name }}
                        </option>
                    @endforeach
                </select>
                @error('asset_type_id')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                <small class="text-muted">فقط نوع‌های مربوط به دسته‌بندی انتخاب‌شده نمایش داده می‌شوند.</small>
            </div>

            @if(isset($asset) && $asset->asset_code)
                <div class="col-12 mb-3">
                    <label for="classification_change_reason" class="form-label">
                        علت تغییر دسته‌بندی یا نوع دارایی
                    </label>
                    <textarea
                        id="classification_change_reason"
                        name="classification_change_reason"
                        class="form-control"
                        rows="2"
                        maxlength="1000"
                        placeholder="فقط اگر دسته‌بندی یا نوع دارایی کددار را تغییر می‌دهید، علت و مستند تغییر را وارد کنید."
                    >{{ old('classification_change_reason') }}</textarea>
                    <div class="form-text">
                        کد دائمی و سوابق قبلی تغییر نمی‌کنند؛ علت تغییر طبقه‌بندی در سابقه حسابرسی ذخیره می‌شود.
                    </div>
                </div>
            @endif

        </div>

    </section>


    <section class="asset-form-section mb-3">

        <h2>
            <i class="bi bi-cpu" aria-hidden="true"></i>
            مشخصات فنی
        </h2>

        <p>برند، مدل، شماره سریال، سازنده و کشور سازنده.</p>

        <div class="row">

            <div class="col-md-6 mb-3">
                <label class="form-label" for="brand">برند</label>
                <input id="brand" type="text" name="brand" class="form-control @error('brand') is-invalid @enderror" value="{{ old('brand', $asset->brand ?? '') }}" maxlength="255" placeholder="مثال: HP">
                @error('brand')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label" for="model">مدل</label>
                <input id="model" type="text" name="model" class="form-control @error('model') is-invalid @enderror" value="{{ old('model', $asset->model ?? '') }}" maxlength="255" placeholder="مثال: ProBook 450 G10">
                @error('model')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label" for="serial_number">شماره سریال</label>
                <input id="serial_number" type="text" name="serial_number" class="form-control @error('serial_number') is-invalid @enderror" value="{{ old('serial_number', $asset->serial_number ?? '') }}" maxlength="255" placeholder="شماره سریال روی برچسب دستگاه">
                @error('serial_number')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label" for="manufacturer">سازنده</label>
                <input id="manufacturer" type="text" name="manufacturer" class="form-control @error('manufacturer') is-invalid @enderror" value="{{ old('manufacturer', $asset->manufacturer ?? '') }}" maxlength="255" placeholder="نام شرکت سازنده">
                @error('manufacturer')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label" for="country">کشور سازنده</label>
                <input id="country" type="text" name="country" class="form-control @error('country') is-invalid @enderror" value="{{ old('country', $asset->country ?? '') }}" maxlength="255" placeholder="مثال: آلمان">
                @error('country')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

        </div>

    </section>


    <section class="asset-form-section mb-3">

        <h2>
            <i class="bi bi-sliders" aria-hidden="true"></i>
            مشخصات اختصاصی نوع دارایی
        </h2>

        <p>ویژگی‌هایی که برای نوع انتخاب‌شده تعریف شده‌اند.</p>

        <div class="card border-info mb-0">

            <div class="card-body">

                <div id="dynamic-asset-attributes">

                    <div id="dynamic-attributes-empty" class="text-muted">
                        ابتدا نوع دارایی را انتخاب کنید.
                    </div>


                    @foreach($types as $type)

                        <div class="dynamic-type-fields" data-asset-type-id="{{ $type->id }}" style="display:none;">

                            @if($type->attributeDefinitions->isEmpty())

                                <div class="alert alert-light border mb-0">
                                    برای این نوع دارایی هنوز ویژگی اختصاصی تعریف نشده است.
                                </div>

                            @else

                                <div class="row">

                                    @foreach($type->attributeDefinitions as $definition)

                                        @php
                                            $savedValue = $dynamicValues[$definition->id] ?? null;
                                            $oldKey = 'dynamic_attributes.'.$definition->id;
                                            $requiredWarehouse = $definition->required_stage === 'warehouse_entry';
                                        @endphp

                                        <div class="col-md-6 mb-3">

                                            <label class="form-label">
                                                {{ $definition->name }}
                                                @if($requiredWarehouse)
                                                    <span class="text-danger">*</span>
                                                @endif
                                            </label>

                                            @switch($definition->data_type)

                                                @case('textarea')
                                                    <textarea
                                                        name="dynamic_attributes[{{ $definition->id }}]"
                                                        rows="3"
                                                        class="form-control"
                                                        placeholder="{{ $definition->placeholder }}"
                                                    >{{ old($oldKey, $savedValue?->value_text) }}</textarea>
                                                    @break

                                                @case('number')
                                                    <div class="input-group">
                                                        <input
                                                            type="number"
                                                            step="any"
                                                            name="dynamic_attributes[{{ $definition->id }}]"
                                                            class="form-control"
                                                            value="{{ old($oldKey, $savedValue?->value_number) }}"
                                                            placeholder="{{ $definition->placeholder }}"
                                                        >
                                                        @if($definition->unit)
                                                            <span class="input-group-text">{{ $definition->unit }}</span>
                                                        @endif
                                                    </div>
                                                    @break

                                                @case('date')
                                                    <input
                                                        type="text"
                                                        name="dynamic_dates_jalali[{{ $definition->id }}]"
                                                        class="form-control jalali-date-input"
                                                        data-jdp
                                                        autocomplete="off"
                                                        aria-label="{{ $definition->name }} (شمسی)"
                                                        placeholder="۱۴۰۵/۰۶/۱۶"
                                                        value="{{ old('dynamic_dates_jalali.'.$definition->id, \App\Support\JalaliDate::input($savedValue?->value_date)) }}"
                                                    >
                                                    @break

                                                @case('boolean')
                                                    @php
                                                        $boolValue = old(
                                                            $oldKey,
                                                            is_null($savedValue?->value_boolean)
                                                                ? ''
                                                                : ($savedValue->value_boolean ? '1' : '0')
                                                        );
                                                    @endphp
                                                    <select name="dynamic_attributes[{{ $definition->id }}]" class="form-select">
                                                        <option value="">انتخاب کنید</option>
                                                        <option value="1" @selected((string) $boolValue === '1')>بله</option>
                                                        <option value="0" @selected((string) $boolValue === '0')>خیر</option>
                                                    </select>
                                                    @break

                                                @case('select')
                                                    <select name="dynamic_attributes[{{ $definition->id }}]" class="form-select">
                                                        <option value="">انتخاب کنید</option>
                                                        @foreach($definition->options as $option)
                                                            <option value="{{ $option->id }}" @selected((string) old($oldKey, $savedValue?->option_id) === (string) $option->id)>
                                                                {{ $option->label }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @break

                                                @case('photo')
                                                    <input
                                                        type="file"
                                                        name="dynamic_attribute_files[{{ $definition->id }}]"
                                                        class="form-control"
                                                        accept="image/jpeg,image/png,image/webp"
                                                    >

                                                    @if($savedValue?->file_path)
                                                        <div class="mt-2">
                                                            <img
                                                                src="{{ asset('storage/'.$savedValue->file_path) }}"
                                                                alt="{{ $definition->name }}"
                                                                style="max-width:180px;max-height:120px;object-fit:cover;border-radius:6px;"
                                                            >
                                                            <div class="small text-muted mt-1">تصویر فعلی</div>
                                                        </div>
                                                    @endif
                                                    @break

                                                @case('text')
                                                @default
                                                    <div class="input-group">
                                                        <input
                                                            type="text"
                                                            name="dynamic_attributes[{{ $definition->id }}]"
                                                            class="form-control"
                                                            value="{{ old($oldKey, $savedValue?->value_text) }}"
                                                            placeholder="{{ $definition->placeholder }}"
                                                        >
                                                        @if($definition->unit)
                                                            <span class="input-group-text">{{ $definition->unit }}</span>
                                                        @endif
                                                    </div>
                                            @endswitch

                                            @php
                                                $dynamicErrorKey = match ($definition->data_type) {
                                                    'photo' => 'dynamic_attribute_files.'.$definition->id,
                                                    'date' => 'dynamic_dates_jalali.'.$definition->id,
                                                    default => 'dynamic_attributes.'.$definition->id,
                                                };
                                            @endphp
                                            @error($dynamicErrorKey)
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @enderror

                                            @if($definition->help_text)
                                                <div class="small text-muted mt-1">{{ $definition->help_text }}</div>
                                            @endif

                                            @switch($definition->required_stage)
                                                @case('warehouse_entry')
                                                    <div class="small text-danger mt-1">الزامی هنگام ورود به انبار</div>
                                                    @break
                                                @case('asset_manager_review')
                                                    <div class="small text-warning mt-1">باید تا بررسی جمعدار اموال تکمیل شود</div>
                                                    @break
                                                @case('before_delivery')
                                                    <div class="small text-warning mt-1">باید قبل از تحویل تکمیل شود</div>
                                                    @break
                                            @endswitch

                                        </div>

                                    @endforeach

                                </div>

                            @endif

                        </div>

                    @endforeach

                </div>

            </div>

        </div>

    </section>


    @unless(isset($asset))

        <section class="asset-form-section mb-3">

            <h2>
                <i class="bi bi-images" aria-hidden="true"></i>
                تصاویر دارایی
            </h2>

            <p>انتخاب چند تصویر؛ پس از ثبت از بخش تصاویر همین پرونده قابل مدیریت است.</p>

            <div class="row">
                <div class="col-md-8 mb-3">
                    <label class="form-label" for="asset_photos">
                        تصاویر دارایی
                        <span class="badge text-bg-light border ms-1" id="asset-photo-count">۰ از ۸</span>
                    </label>
                    <input
                        id="asset_photos"
                        type="file"
                        name="photos[]"
                        class="form-control @error('photos') is-invalid @enderror"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                    >
                    @error('photos')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    @error('photos.*')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                    <small class="text-muted">
                        فرمت‌های JPG، PNG و WEBP؛ حداکثر ۸ تصویر و حداکثر حجم هر تصویر ۵ مگابایت. تصویر اول به عنوان تصویر اصلی پرونده نمایش داده می‌شود.
                    </small>
                    <div id="asset-photo-error" class="text-danger small mt-1" hidden></div>
                    <div id="asset-photo-previews" class="asset-photo-previews" aria-live="polite"></div>
                </div>
            </div>

        </section>

    @endunless


    <section class="asset-form-section mb-3">

        <h2>
            <i class="bi bi-chat-left-text" aria-hidden="true"></i>
            توضیحات و وضعیت
        </h2>

        <p>توضیح آزاد و فعال‌بودن پروندهٔ دارایی.</p>

        <div class="row">

            <div class="col-md-8 mb-3">
                <label class="form-label" for="description">توضیحات</label>
                <textarea id="description" name="description" rows="4" class="form-control @error('description') is-invalid @enderror" placeholder="هر نکته مهم درباره دارایی، مانند وضعیت ظاهری یا لوازم همراه">{{ old('description', $asset->description ?? '') }}</textarea>
                @error('description')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-4 mb-3">
                <label class="form-label d-block">وضعیت</label>
                <div class="asset-form-switch">
                    <div class="form-check">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            value="1"
                            name="is_active"
                            id="asset_is_active"
                            @checked(old('is_active', $asset->is_active ?? true))
                        >
                        <label class="form-check-label" for="asset_is_active">فعال باشد</label>
                    </div>
                    <div class="small text-muted mt-1">
                        دارایی غیرفعال در فهرست‌های عملیاتی پیشنهاد نمی‌شود.
                    </div>
                </div>
            </div>

        </div>

    </section>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {

    const categorySelect =
        document.getElementById(
            'asset_category_id'
        );

    const typeSelect =
        document.getElementById(
            'asset_type_id'
        );


    if (
        !categorySelect
        ||
        !typeSelect
    ) {
        return;
    }


    function refreshDynamicAttributes() {

        const selectedTypeId =
            String(
                typeSelect.value
                ||
                ''
            );


        const emptyMessage =
            document.getElementById(
                'dynamic-attributes-empty'
            );


        const groups =
            document.querySelectorAll(
                '.dynamic-type-fields'
            );


        let found =
            false;


        groups.forEach(
            function (group) {

                const matches =
                    selectedTypeId !== ''
                    &&
                    String(
                        group.dataset.assetTypeId
                    )
                    ===
                    selectedTypeId;


                group.style.display =
                    matches
                        ? ''
                        : 'none';


                group
                    .querySelectorAll(
                        'input, select, textarea'
                    )
                    .forEach(
                        function (field) {

                            field.disabled =
                                !matches;
                        }
                    );


                if (matches) {
                    found = true;
                }
            }
        );


        if (emptyMessage) {

            emptyMessage.style.display =
                found
                    ? 'none'
                    : '';
        }
    }

    function filterAssetTypes(
        resetSelection
    ) {

        const categoryId =
            String(
                categorySelect.value
                ||
                ''
            );


        const currentTypeId =
            String(
                typeSelect.value
                ||
                ''
            );


        let currentStillValid =
            false;


        Array
            .from(
                typeSelect.options
            )
            .forEach(
                function (option, index) {

                    if (
                        index === 0
                    ) {
                        return;
                    }


                    const matches =
                        categoryId !== ''
                        &&
                        String(
                            option.dataset.categoryId
                            ||
                            ''
                        )
                        ===
                        categoryId;


                    option.hidden =
                        !matches;

                    option.disabled =
                        !matches;


                    if (
                        matches
                        &&
                        String(option.value)
                        ===
                        currentTypeId
                    ) {

                        currentStillValid =
                            true;
                    }
                }
            );


        if (
            resetSelection
            ||
            !currentStillValid
        ) {

            typeSelect.value =
                '';
        }


        typeSelect.disabled =
            categoryId === '';


        typeSelect.options[0].textContent =
            categoryId === ''
                ? 'ابتدا دسته‌بندی را انتخاب کنید'
                : 'نوع دارایی را انتخاب کنید';
    }


    typeSelect.addEventListener(
        'change',
        function () {

            refreshDynamicAttributes();
        }
    );

    categorySelect.addEventListener(
        'change',
        function () {

            filterAssetTypes(
                true
            );
        }
    );


    filterAssetTypes(
        false
    );

    refreshDynamicAttributes();
});
</script>


<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('asset-create-form')
        || document.querySelector('.asset-form')?.closest('form');

    if (!form) {
        return;
    }

    const toFa = value => String(value).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)]);

    const siteSelect = document.getElementById('warehouse_site_id');
    const titleInput = document.getElementById('title');
    const categorySelect = document.getElementById('asset_category_id');
    const typeSelect = document.getElementById('asset_type_id');
    const inventoryInput = document.getElementById('inventory_code');
    const technicalNames = ['brand', 'model', 'serial_number', 'manufacturer', 'country'];
    const maxPhotos = 8;

    const selectedText = select => {
        if (!select || select.disabled || select.selectedIndex <= 0) {
            return '';
        }
        return select.options[select.selectedIndex].textContent.trim();
    };

    const setSummaryText = (id, value, fallback) => {
        const node = document.getElementById(id);
        if (node) {
            node.textContent = value === '' ? fallback : value;
        }
    };

    const technicalFilled = () => technicalNames.some(name => {
        const field = form.querySelector('[name="' + name + '"]');
        return field && field.value.trim() !== '';
    }) || Array.from(form.querySelectorAll('.dynamic-type-fields')).some(group =>
        group.style.display !== 'none'
        && Array.from(group.querySelectorAll('input, select, textarea')).some(field =>
            !field.disabled && field.type !== 'file' && String(field.value).trim() !== ''
        )
    );

    const selectedPhotoCount = () => {
        const input = document.getElementById('asset_photos');
        return input && input.files ? input.files.length : 0;
    };

    function updateSummary() {
        if (!document.getElementById('asset-summary-site')) {
            return;
        }

        const title = titleInput ? titleInput.value.trim() : '';
        const category = selectedText(categorySelect);
        const type = selectedText(typeSelect);
        const site = selectedText(siteSelect);
        const inventory = inventoryInput ? inventoryInput.value.trim() : '';
        const photoCount = selectedPhotoCount();

        setSummaryText('asset-summary-site', site, '—');
        setSummaryText('asset-summary-title', title, '—');
        setSummaryText('asset-summary-category', category, '—');
        setSummaryText('asset-summary-type', type, '—');
        setSummaryText('asset-summary-inventory', inventory, '—');
        setSummaryText('asset-summary-photos', photoCount > 0 ? toFa(photoCount) + ' تصویر' : '۰ تصویر', '۰ تصویر');

        const steps = {
            site: site !== '',
            base: title !== '' && category !== '' && type !== '',
            technical: technicalFilled(),
            photos: photoCount > 0,
        };

        const done = Object.values(steps).filter(Boolean).length;
        const percent = Math.round((done / 4) * 100);

        const percentNode = document.getElementById('asset-progress-percent');
        if (percentNode) {
            percentNode.textContent = toFa(percent) + '٪';
        }

        const progressBar = document.getElementById('asset-progress-bar');
        if (progressBar) {
            progressBar.setAttribute('aria-valuenow', String(percent));
            const fill = progressBar.querySelector('span');
            if (fill) {
                fill.style.width = percent + '%';
            }
        }

        document.querySelectorAll('.asset-checklist li').forEach(item => {
            const ok = Boolean(steps[item.dataset.step]);
            item.classList.toggle('is-done', ok);
            const icon = item.querySelector('i');
            if (icon) {
                icon.className = ok ? 'bi bi-check-circle-fill' : 'bi bi-circle';
            }
        });
    }

    const photosInput = document.getElementById('asset_photos');
    const previewsBox = document.getElementById('asset-photo-previews');
    const photoCountBadge = document.getElementById('asset-photo-count');
    const photoError = document.getElementById('asset-photo-error');
    let photoUrls = [];

    function refreshPhotoPreviews() {
        if (!photosInput) {
            return;
        }

        photoUrls.forEach(url => URL.revokeObjectURL(url));
        photoUrls = [];

        if (previewsBox) {
            previewsBox.innerHTML = '';
        }

        const files = Array.from(photosInput.files || []);

        files.slice(0, maxPhotos).forEach((file, index) => {
            if (!file.type.startsWith('image/')) {
                return;
            }

            const url = URL.createObjectURL(file);
            photoUrls.push(url);

            if (!previewsBox) {
                return;
            }

            const figure = document.createElement('figure');
            figure.className = 'asset-photo-preview';

            const image = document.createElement('img');
            image.src = url;
            image.alt = file.name;
            figure.appendChild(image);

            if (index === 0) {
                const badge = document.createElement('span');
                badge.className = 'asset-photo-preview-badge';
                badge.textContent = 'تصویر اصلی';
                figure.appendChild(badge);
            }

            previewsBox.appendChild(figure);
        });

        if (photoCountBadge) {
            photoCountBadge.textContent = toFa(files.length) + ' از ۸';
        }

        let error = '';

        if (files.length > maxPhotos) {
            error = 'حداکثر ۸ تصویر می‌توانید انتخاب کنید؛ ' + toFa(files.length - maxPhotos) + ' تصویر اضافه است.';
        } else {
            const oversized = files.find(file => file.size > 5 * 1024 * 1024);
            if (oversized) {
                error = 'حجم تصویر «' + oversized.name + '» بیشتر از ۵ مگابایت است.';
            }
        }

        if (photoError) {
            photoError.hidden = error === '';
            photoError.textContent = error;
        }

        photosInput.setCustomValidity(error);
        updateSummary();
    }

    if (photosInput) {
        photosInput.addEventListener('change', refreshPhotoPreviews);
    }

    form.addEventListener('input', updateSummary);
    form.addEventListener('change', updateSummary);

    form.addEventListener('submit', function (event) {
        if (!form.checkValidity()) {
            return;
        }

        if (form.dataset.submitting === '1') {
            event.preventDefault();
            return;
        }

        form.dataset.submitting = '1';

        form.querySelectorAll('button[type="submit"]').forEach(button => {
            button.disabled = true;
        });
    });

    updateSummary();
});
</script>


@include('partials.jalali-datepicker')
