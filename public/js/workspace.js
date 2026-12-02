/*
 * اموال‌یار — رفتار پوستهٔ مشترک
 * پنل کناری (جمع‌شدن، دراور موبایل، جست‌وجو)، جست‌وجوی سلکت‌ها،
 * تأییدیه‌های SweetAlert2 و کارهای کوچک عمومی.
 */
(function () {
    'use strict';

    const SIDEBAR_COLLAPSE_KEY = 'amvalyar.sidebar.collapsed';
    const normalize = (value) => String(value ?? '')
        .replace(/[يى]/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/[\u200c\s]+/g, '')
        .toLocaleLowerCase('fa');

    function initSidebar() {
        const body = document.body;
        const sidebar = document.getElementById('appSidebar');
        if (!sidebar) {
            return;
        }

        const openButton = document.getElementById('sidebarMobileOpen');
        const closeButton = document.getElementById('sidebarMobileClose');
        const overlay = document.getElementById('appSidebarOverlay');
        const collapseButton = document.getElementById('sidebarCollapseToggle');

        const openSidebar = () => body.classList.add('app-sidebar-mobile-open');
        const closeSidebar = () => body.classList.remove('app-sidebar-mobile-open');

        openButton?.addEventListener('click', openSidebar);
        closeButton?.addEventListener('click', closeSidebar);
        overlay?.addEventListener('click', closeSidebar);

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeSidebar();
            }
        });

        window.addEventListener('resize', () => {
            if (window.innerWidth > 900) {
                closeSidebar();
            }
        });

        try {
            if (window.localStorage.getItem(SIDEBAR_COLLAPSE_KEY) === '1') {
                body.classList.add('app-sidebar-collapsed');
            }
        } catch (error) {
            /* حالت خصوصی مرورگر: بی‌خیال */
        }

        collapseButton?.addEventListener('click', () => {
            const collapsed = body.classList.toggle('app-sidebar-collapsed');
            try {
                window.localStorage.setItem(SIDEBAR_COLLAPSE_KEY, collapsed ? '1' : '0');
            } catch (error) {
                /* بی‌خیال */
            }
        });

        sidebar.querySelectorAll('[data-sidebar-toggle]').forEach((button) => {
            button.addEventListener('click', () => {
                const group = button.closest('[data-sidebar-group]');
                if (!group) {
                    return;
                }
                const isOpen = group.classList.toggle('is-open');
                button.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
        });
    }

    function initSidebarSearch() {
        const sidebar = document.getElementById('appSidebar');
        const input = document.getElementById('sidebarSearch');
        if (!sidebar || !input) {
            return;
        }

        input.addEventListener('input', () => {
            const term = normalize(input.value.trim());
            sidebar.classList.toggle('app-sidebar--filtering', term !== '');

            sidebar.querySelectorAll('[data-sidebar-group]').forEach((group) => {
                if (!group.dataset.defaultOpen) {
                    group.dataset.defaultOpen = group.classList.contains('is-open') ? '1' : '0';
                }

                const links = [...group.querySelectorAll('.app-nav-item')];
                let visible = 0;

                links.forEach((link) => {
                    const matches = term === '' || normalize(link.textContent).includes(term);
                    link.hidden = !matches;
                    link.style.display = matches ? '' : 'none';
                    if (matches) {
                        visible += 1;
                    }
                });

                group.hidden = visible === 0;

                const shouldOpen = term !== '' ? visible > 0 : group.dataset.defaultOpen === '1';
                group.classList.toggle('is-open', shouldOpen);
                group.querySelector('[data-sidebar-toggle]')
                    ?.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
            });
        });
    }

    function initSelectSearch() {
        const minimumOptions = 12;

        const isCandidate = (select) => !select.multiple
            && select.dataset.search !== 'off'
            && !select.closest('.select-search-wrap');

        const enhance = (select) => {
            const wrapper = document.createElement('div');
            wrapper.className = 'select-search-wrap';
            select.parentNode.insertBefore(wrapper, select);
            wrapper.appendChild(select);

            const input = document.createElement('input');
            input.type = 'search';
            input.className = 'select-search-input';
            input.placeholder = select.dataset.searchPlaceholder || 'جست‌وجو در فهرست…';
            input.setAttribute('aria-label', input.placeholder);
            input.autocomplete = 'off';
            wrapper.insertBefore(input, select);

            const empty = document.createElement('div');
            empty.className = 'select-search-empty';
            empty.hidden = true;
            empty.textContent = 'موردی با این عبارت پیدا نشد.';
            wrapper.appendChild(empty);

            input.addEventListener('input', () => {
                const term = normalize(input.value.trim());
                let visible = 0;

                Array.from(select.options).forEach((option) => {
                    const matches = term === '' || normalize(option.textContent).includes(term);
                    option.hidden = !matches;
                    if (matches) {
                        visible += 1;
                    }
                });

                empty.hidden = visible > 0;
            });
        };

        /*
         * کادر جست‌وجو فقط برای فهرست‌های بلند و در فرم‌های ثبت/ویرایش
         * ساخته می‌شود. فرم‌های فیلتر (GET) جست‌وجوی متنی خودشان را دارند
         * و افزودن کادر به بعضی ستون‌ها ارتفاع ردیف را به‌هم می‌زد.
         */
        document.querySelectorAll('select').forEach((select) => {
            if (!isCandidate(select) || select.options.length < minimumOptions) {
                return;
            }

            const method = (select.closest('form')?.getAttribute('method') || 'post').toLowerCase();

            if (method !== 'get') {
                enhance(select);
            }
        });
    }

    function initConfirmForms() {
        if (typeof window.Swal === 'undefined') {
            return;
        }

        /*
         * ویوهای قدیمی از onsubmit="return confirm('…')" استفاده می‌کنند.
         * پیام را برمی‌داریم و به data-confirm تبدیل می‌کنیم تا همان
         * تأییدیه با SweetAlert2 نمایش داده شود؛ منطق دیگری در آن
         * ویژگی باشد، دست‌نخورده می‌ماند.
         */
        document.querySelectorAll('form[onsubmit]').forEach((form) => {
            const handler = form.getAttribute('onsubmit') || '';
            const match = handler.match(/^\s*return\s+confirm\(\s*['"]([^'"]*)['"]\s*\)\s*;?\s*$/);

            if (!match) {
                return;
            }

            form.dataset.confirm = match[1];
            form.removeAttribute('onsubmit');
        });

        document.addEventListener('submit', (event) => {
            const form = event.target instanceof Element
                ? event.target.closest('form[data-confirm]')
                : null;


            if (!form || form.dataset.confirmed === '1') {
                return;
            }

            event.preventDefault();

            window.Swal.fire({
                title: 'تأیید عملیات',
                text: form.dataset.confirm,
                icon: form.dataset.confirmIcon || 'warning',
                showCancelButton: true,
                confirmButtonText: form.dataset.confirmButton || 'بله، ادامه بده',
                cancelButtonText: 'انصراف',
                reverseButtons: true,
                focusCancel: true,
            }).then((result) => {
                if (result.isConfirmed) {
                    form.dataset.confirmed = '1';
                    form.submit();
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initSidebar();
        initSidebarSearch();
        initSelectSearch();
        initConfirmForms();
    });
})();
