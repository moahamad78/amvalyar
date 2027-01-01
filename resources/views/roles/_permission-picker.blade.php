@php
    $selectedPermissionIds = array_map('intval', old('permission_ids', $checkedPermissions ?? []));
    $catalog = $permissionCatalog ?? [];
@endphp

<style>
    .perm-picker { --perm-accent: var(--tenant-accent, #2563eb); }
    .perm-picker .perm-toolbar {
        display: flex; flex-wrap: wrap; gap: 10px; align-items: center;
        padding: 12px; border: 1px solid var(--ws-line, #e5e9f2); border-radius: 14px;
        background: var(--ws-surface-soft, #f8fafc); margin-bottom: 14px;
    }
    .perm-picker .perm-search { position: relative; flex: 1 1 240px; max-width: 360px; }
    .perm-picker .perm-search i { position: absolute; inset-inline-start: 12px; top: 50%; transform: translateY(-50%); color: var(--ws-muted, #64748b); }
    .perm-picker .perm-search input {
        width: 100%; border: 1px solid var(--ws-line, #e5e9f2); border-radius: 10px;
        padding: 8px 36px 8px 12px; background: #fff; font-size: .9rem;
    }
    .perm-picker .perm-filter { display: inline-flex; background: #fff; border: 1px solid var(--ws-line, #e5e9f2); border-radius: 10px; overflow: hidden; }
    .perm-picker .perm-filter button {
        border: 0; background: transparent; padding: 7px 12px; font-size: .82rem; color: var(--ws-muted, #64748b); cursor: pointer;
    }
    .perm-picker .perm-filter button.is-active { background: var(--perm-accent); color: #fff; }
    .perm-picker .perm-counter {
        display: inline-flex; align-items: center; gap: 6px; font-size: .85rem; font-weight: 600;
        padding: 6px 12px; border-radius: 999px; background: color-mix(in srgb, var(--perm-accent) 12%, #fff);
        color: color-mix(in srgb, var(--perm-accent) 80%, #000);
    }
    .perm-picker .perm-category { margin-bottom: 22px; }
    .perm-picker .perm-category-head {
        display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px;
        margin-bottom: 10px; padding-bottom: 6px; border-bottom: 1px dashed var(--ws-line, #e5e9f2);
    }
    .perm-picker .perm-category-head h3 { font-size: 1rem; font-weight: 700; margin: 0; display: flex; align-items: center; gap: 8px; }
    .perm-picker .perm-category-head .perm-category-count { font-size: .78rem; color: var(--ws-muted, #64748b); }
    .perm-picker .perm-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; }
    .perm-picker .perm-module {
        border: 1px solid var(--ws-line, #e5e9f2); border-radius: 14px; background: #fff;
        padding: 14px; display: flex; flex-direction: column; gap: 10px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04); transition: border-color .15s, box-shadow .15s;
    }
    .perm-picker .perm-module:hover { border-color: color-mix(in srgb, var(--perm-accent) 45%, #fff); box-shadow: 0 8px 22px -16px rgba(15, 23, 42, .4); }
    .perm-picker .perm-module.is-selected { border-color: color-mix(in srgb, var(--perm-accent) 55%, #fff); background: color-mix(in srgb, var(--perm-accent) 4%, #fff); }
    .perm-picker .perm-module-head { display: flex; align-items: flex-start; gap: 10px; }
    .perm-picker .perm-module-icon {
        width: 38px; height: 38px; flex: 0 0 38px; border-radius: 11px; display: grid; place-items: center;
        background: color-mix(in srgb, var(--perm-accent) 12%, #fff); color: var(--perm-accent); font-size: 1.05rem;
    }
    .perm-picker .perm-module-head strong { display: block; font-size: .92rem; }
    .perm-picker .perm-module-head small { display: block; color: var(--ws-muted, #64748b); font-size: .76rem; line-height: 1.6; }
    .perm-picker .perm-group-toggle {
        margin-inline-start: auto; border: 1px solid var(--ws-line, #e5e9f2); background: #fff;
        border-radius: 8px; padding: 3px 8px; font-size: .72rem; color: var(--ws-muted, #64748b); cursor: pointer; white-space: nowrap;
    }
    .perm-picker .perm-group-toggle:hover { color: var(--perm-accent); border-color: var(--perm-accent); }
    .perm-picker .perm-actions { display: flex; flex-direction: column; gap: 6px; }
    .perm-picker .perm-action {
        position: relative; display: flex; align-items: center; gap: 9px; cursor: pointer;
        border: 1px solid var(--ws-line, #e5e9f2); border-radius: 10px; padding: 8px 10px;
        transition: border-color .15s, background .15s; margin: 0;
    }
    .perm-picker .perm-action:hover { border-color: color-mix(in srgb, var(--perm-accent) 40%, #fff); }
    .perm-picker .perm-action input { position: absolute; opacity: 0; pointer-events: none; }
    .perm-picker .perm-action-box {
        width: 20px; height: 20px; flex: 0 0 20px; border-radius: 6px; border: 1.5px solid #cbd5e1;
        display: grid; place-items: center; color: #fff; font-size: .75rem; background: #fff;
    }
    .perm-picker .perm-action-box i { opacity: 0; }
    .perm-picker .perm-action.is-checked { border-color: color-mix(in srgb, var(--perm-accent) 50%, #fff); background: color-mix(in srgb, var(--perm-accent) 7%, #fff); }
    .perm-picker .perm-action.is-checked .perm-action-box { background: var(--perm-accent); border-color: var(--perm-accent); }
    .perm-picker .perm-action.is-checked .perm-action-box i { opacity: 1; }
    .perm-picker .perm-action-text { display: flex; flex-direction: column; line-height: 1.4; }
    .perm-picker .perm-action-text strong { font-size: .83rem; font-weight: 600; }
    .perm-picker .perm-action-text small { color: var(--ws-muted, #64748b); font-size: .68rem; direction: ltr; text-align: right; }
    .perm-picker .perm-empty { text-align: center; color: var(--ws-muted, #64748b); padding: 30px 10px; }
    .perm-picker .perm-hidden { display: none !important; }
    @media (max-width: 576px) { .perm-picker .perm-grid { grid-template-columns: 1fr; } }
</style>

<div class="perm-picker" id="permissionPicker">
    <div class="perm-toolbar">
        <div class="perm-search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" id="permSearch" placeholder="جست‌وجوی بخش یا دسترسی…" autocomplete="off" aria-label="جست‌وجوی دسترسی">
        </div>
        <div class="perm-filter" role="group" aria-label="فیلتر نمایش">
            <button type="button" class="is-active" data-perm-filter="all">همه بخش‌ها</button>
            <button type="button" data-perm-filter="selected">فقط انتخاب‌شده‌ها</button>
        </div>
        <span class="perm-counter ms-auto">
            <i class="bi bi-check2-circle" aria-hidden="true"></i>
            <span id="permSelectedCount">{{ count($selectedPermissionIds) }}</span> دسترسی انتخاب شده
        </span>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-primary" id="permSelectAll">انتخاب همه</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="permClearAll">پاک کردن همه</button>
        </div>
    </div>

    @foreach($catalog as $category)
        <section class="perm-category" data-category>
            <div class="perm-category-head">
                <h3>
                    <i class="bi bi-collection" aria-hidden="true"></i>
                    {{ $category['category'] }}
                    <span class="perm-category-count" data-category-count></span>
                </h3>
                <button type="button" class="btn btn-sm btn-light" data-category-toggle>
                    انتخاب همه این دسته
                </button>
            </div>

            <div class="perm-grid">
                @foreach($category['modules'] as $module)
                    @php
                        $moduleSelected = collect($module['permissions'])->filter(
                            fn (array $permission): bool => in_array($permission['id'], $selectedPermissionIds, true)
                        )->count();
                        $moduleSearch = mb_strtolower(
                            $module['label'].' '.$module['description'].' '.collect($module['permissions'])->pluck('label')->implode(' ')
                        );
                    @endphp
                    <article class="perm-module {{ $moduleSelected > 0 ? 'is-selected' : '' }}"
                             data-module
                             data-module-key="{{ $module['key'] }}"
                             data-search="{{ $moduleSearch }}">
                        <div class="perm-module-head">
                            <span class="perm-module-icon"><i class="bi bi-{{ $module['icon'] }}" aria-hidden="true"></i></span>
                            <div class="flex-grow-1">
                                <strong>{{ $module['label'] }}</strong>
                                <small>{{ $module['description'] }}</small>
                            </div>
                            <button type="button" class="perm-group-toggle" data-group-toggle="{{ $module['key'] }}">
                                همه
                            </button>
                        </div>

                        <div class="perm-actions">
                            @foreach($module['permissions'] as $permission)
                                @php($checked = in_array($permission['id'], $selectedPermissionIds, true))
                                <label class="perm-action {{ $checked ? 'is-checked' : '' }}">
                                    <input type="checkbox"
                                           class="permission-box"
                                           name="permission_ids[]"
                                           value="{{ $permission['id'] }}"
                                           data-module="{{ $module['key'] }}"
                                           @checked($checked)>
                                    <span class="perm-action-box"><i class="bi bi-check-lg" aria-hidden="true"></i></span>
                                    <span class="perm-action-text">
                                        <strong>{{ $permission['label'] }}</strong>
                                        <small>{{ $permission['name'] }}</small>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach

    <p class="perm-empty" id="permEmpty" hidden>دسترسی‌ای با این جست‌وجو پیدا نشد.</p>
</div>

<script>
(function () {
    const root = document.getElementById('permissionPicker');
    if (!root) return;

    const getBoxes = () => Array.from(root.querySelectorAll('.permission-box'));
    const getModules = () => Array.from(root.querySelectorAll('[data-module]')).filter(el => el.classList.contains('perm-module'));
    const getCategories = () => Array.from(root.querySelectorAll('[data-category]'));
    let filterMode = 'all';
    const searchInput = document.getElementById('permSearch');

    function refresh() {
        const selected = getBoxes().filter(box => box.checked);
        document.getElementById('permSelectedCount').textContent = selected.length;

        getBoxes().forEach(box => {
            if (box.closest('.perm-action')) box.closest('.perm-action').classList.toggle('is-checked', box.checked);
        });

        getModules().forEach(module => {
            const moduleBoxes = Array.from(module.querySelectorAll('.permission-box'));
            const moduleSelected = moduleBoxes.filter(box => box.checked).length;
            module.classList.toggle('is-selected', moduleSelected > 0);

            const toggle = module.querySelector('[data-group-toggle]');
            if (toggle) toggle.textContent = moduleBoxes.length > 0 && moduleSelected === moduleBoxes.length ? 'حذف گروه' : 'همه';
        });

        getCategories().forEach(category => {
            const categoryBoxes = Array.from(category.querySelectorAll('.permission-box'));
            const count = categoryBoxes.filter(box => box.checked).length;
            const counter = category.querySelector('[data-category-count]');
            if (counter) counter.textContent = '(' + count + ' از ' + categoryBoxes.length + ')';
            const button = category.querySelector('[data-category-toggle]');
            if (button) button.textContent = categoryBoxes.length > 0 && count === categoryBoxes.length ? 'حذف انتخاب دسته' : 'انتخاب همه این دسته';
        });

        applyFilters();
    }

    function applyFilters() {
        const term = (searchInput ? searchInput.value : '').trim().toLowerCase();
        let visibleModules = 0;

        getModules().forEach(module => {
            const moduleBoxes = Array.from(module.querySelectorAll('.permission-box'));
            const hasSelected = moduleBoxes.some(box => box.checked);
            const matchesSearch = term === '' || (module.dataset.search || '').includes(term);
            const matchesFilter = filterMode === 'all' || hasSelected;
            const visible = matchesSearch && matchesFilter;
            module.classList.toggle('perm-hidden', !visible);
            if (visible) visibleModules++;
        });

        getCategories().forEach(category => {
            const anyVisible = Array.from(category.querySelectorAll('.perm-module'))
                .some(module => !module.classList.contains('perm-hidden'));
            category.classList.toggle('perm-hidden', !anyVisible);
        });

        const empty = document.getElementById('permEmpty');
        if (empty) empty.hidden = visibleModules > 0;
    }

    root.addEventListener('change', event => {
        if (event.target.classList.contains('permission-box')) refresh();
    });

    root.addEventListener('click', event => {
        const groupToggle = event.target.closest('[data-group-toggle]');
        if (groupToggle) {
            const module = groupToggle.closest('.perm-module');
            const moduleBoxes = Array.from(module.querySelectorAll('.permission-box'));
            const allChecked = moduleBoxes.every(box => box.checked);
            moduleBoxes.forEach(box => { box.checked = !allChecked; });
            refresh();
            return;
        }

        const categoryToggle = event.target.closest('[data-category-toggle]');
        if (categoryToggle) {
            const category = categoryToggle.closest('[data-category]');
            const categoryBoxes = Array.from(category.querySelectorAll('.permission-box'));
            const allChecked = categoryBoxes.every(box => box.checked);
            categoryBoxes.forEach(box => { box.checked = !allChecked; });
            refresh();
            return;
        }

        const filterButton = event.target.closest('[data-perm-filter]');
        if (filterButton) {
            filterMode = filterButton.dataset.permFilter;
            root.querySelectorAll('[data-perm-filter]').forEach(button => {
                button.classList.toggle('is-active', button === filterButton);
            });
            applyFilters();
        }
    });

    document.getElementById('permSelectAll')?.addEventListener('click', () => {
        getBoxes().forEach(box => { box.checked = true; });
        refresh();
    });

    document.getElementById('permClearAll')?.addEventListener('click', () => {
        getBoxes().forEach(box => { box.checked = false; });
        refresh();
    });

    searchInput?.addEventListener('input', applyFilters);

    refresh();
})();
</script>
