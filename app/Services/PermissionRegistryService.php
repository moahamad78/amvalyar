<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use FilesystemIterator;
use Illuminate\Support\Collection;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class PermissionRegistryService
{
    private const CORE = [
        'users' => [
            'view',
            'create',
            'edit',
            'delete',
        ],

        'roles' => [
            'view',
            'create',
            'edit',
            'delete',
        ],

        'permissions' => [
            'manage',
        ],

        'assets' => [
            'view',
            'view_all',
            'financial',
            'financial_edit',
            'create',
            'edit',
            'delete',
            'transfer',
            'delivery',
            'return',
        ],

        'reports' => [
            'view',
            'export',
        ],

        'sites' => [
            'view',
            'create',
            'edit',
            'delete',
        ],

        'departments' => [
            'view',
            'create',
            'edit',
            'delete',
        ],

        'locations' => [
            'view',
            'create',
            'edit',
            'delete',
        ],

        'employees' => [
            'view',
            'create',
            'edit',
            'delete',
        ],

        'workflows' => [
            'view',
            'create',
            'edit',
            'delete',
        ],

        'approvals' => [
            'view',
            'act',
        ],

        'inventory_requests' => [
            'view',
            'create',
            'edit',
            'delete',
            'submit',
        ],

        'asset_types' => [
            'manage',
        ],

        'asset_attributes' => [
            'manage',
        ],

        'asset_completeness' => [
            'view',
        ],

        'company_storage' => [
            'manage',
        ],

        'stocktakes' => [
            'view',
            'create',
            'start',
            'count',
            'finalize',
            'reconcile',
        ],
        'warehouse_inventory' => ['view'],
        'warehouse_accesses' => ['manage'],
        'asset_repairs' => [
            'view',
            'create',
            'manage',
        ],
        'asset_movement_requests' => [
            'view',
            'create',
        ],
        'asset_transactions' => [
            'view',
        ],
        'asset_manager_requests' => [
            'view',
        ],
        'organizational_assets' => [
            'view',
        ],
        'specialist_approvals' => [
            'view',
            'act',
        ],
        'delivery_disputes' => [
            'view',
            'manage',
        ],
        'final_warehouse_deliveries' => [
            'view',
            'act',
        ],
        'warehouse_recoveries' => [
            'view',
            'act',
        ],
        'task_center' => [
            'view',
        ],
        'operational_alerts' => [
            'view',
        ],
        'bulk_import' => [
            'manage',
        ],
        'initial_setup' => [
            'manage',
        ],
    ];

    private const MODULE_LABELS = [
        'users' => 'کاربران',

        'roles' => 'نقش‌ها',

        'permissions' => 'دسترسی‌ها',

        'assets' => 'اموال',

        'reports' => 'گزارش‌ها',

        'sites' => 'سایت‌ها',

        'departments' => 'واحدهای سازمانی',

        'locations' => 'مکان‌ها',

        'employees' => 'پرسنل',

        'workflows' => 'گردش کار',

        'approvals' => 'تأییدها',

        'inventory_requests' => 'درخواست کالا',

        'asset_types' => 'انواع دارایی',

        'asset_attributes' => 'ویژگی‌های شناسنامه اموال',

        'asset_completeness' => 'نواقص شناسنامه اموال',

        'company_storage' => 'فضای ذخیره‌سازی شرکت',

        'companies' => 'شرکت‌ها',

        'bulk_import' => 'ورود گروهی',

        'asset_repairs' => 'تعمیر و نگهداری اموال',

        'asset_movement_requests' => 'درخواست جابه‌جایی اموال',

        'asset_manager_requests' => 'درخواست‌های مدیر اموال',

        'asset_transactions' => 'گردش اموال',

        'delivery_disputes' => 'اختلاف و مغایرت تحویل',

        'initial_setup' => 'راه‌اندازی اولیه اموال',

        'asset_reference' => 'داده‌های مرجع اموال',

        'asset_settings' => 'تنظیمات اموال',

        'organizational_assets' => 'اموال سازمانی',

        'final_warehouse_deliveries' => 'تحویل نهایی انبار',

        'warehouse_recoveries' => 'بازیابی انبار',

        'warehouse_inventory' => 'موجودی انبارهای سایت',
        'warehouse_accesses' => 'دسترسی انبارهای سایت',

        'specialist_approvals' => 'تأیید تخصصی',

        'operational_alerts' => 'هشدارهای عملیاتی',

        'task_center' => 'مرکز کارها',
    ];

    private const ACTION_LABELS = [
        'view' => 'مشاهده',

        'create' => 'ایجاد',

        'edit' => 'ویرایش',

        'delete' => 'حذف',

        'manage' => 'مدیریت',

        'transfer' => 'انتقال',

        'delivery' => 'تحویل',

        'return' => 'عودت',

        'export' => 'خروجی گرفتن',

        'submit' => 'ارسال برای تأیید',

        'start' => 'شروع',

        'count' => 'ثبت شمارش',

        'finalize' => 'نهایی‌سازی',
        'reconcile' => 'رسیدگی مغایرت انبارگردانی',

        'financial_edit' => 'ویرایش اطلاعات مالی',

        'financial' => 'مشاهده اطلاعات مالی و استهلاک اموال',

        'view_all' => 'مشاهده همه اموال شرکت',

        'act' => 'اقدام روی تأیید',
    ];

    /**
     * Legacy permission -> granular permissions introduced for newer sections.
     * Old roles keep their access through these mappings; the access page can
     * grant each section independently from now on.
     *
     * @var array<string, list<string>>
     */
    private const LEGACY_MAP = [
        'asset_transactions.view' => ['assets.view'],
        'asset_manager_requests.view' => ['asset_completeness.view'],
        'organizational_assets.view' => ['assets.view'],
        'specialist_approvals.view' => ['approvals.view'],
        'specialist_approvals.act' => ['approvals.act'],
        'delivery_disputes.view' => ['approvals.act'],
        'delivery_disputes.manage' => ['approvals.act'],
        'final_warehouse_deliveries.view' => ['approvals.view'],
        'final_warehouse_deliveries.act' => ['approvals.act'],
        'warehouse_recoveries.view' => ['approvals.view'],
        'warehouse_recoveries.act' => ['approvals.act'],
        'bulk_import.manage' => ['assets.create'],
        'initial_setup.manage' => ['assets.create'],
    ];

    /**
     * Roles whose organizational scope is not "self". They keep operational
     * alerts when granular permissions are introduced.
     *
     * @var list<string>
     */
    private const COMPANY_SCOPE_ROLES = [
        'admin', 'company_admin', 'finance_manager', 'accounting_head',
        'inspection_head', 'ceo', 'asset_manager', 'chief_asset_keeper',
        'warehouse_manager', 'warehouse_supervisor', 'unit_manager',
        'engineering_head', 'production_planning_head', 'production_head',
        'qc_rnd_head', 'administrative_head', 'factory_manager',
        'commercial_manager', 'hr_manager', 'systems_manager',
    ];

    /**
     * Category, icon and short description for every permission module.
     *
     * @var array<string, array{category: string, icon: string, description: string}>
     */
    private const MODULE_META = [
        'assets' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'box-seam', 'description' => 'مشاهده، ثبت، ویرایش و عملیات اصلی دارایی‌ها'],
        'asset_transactions' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'arrow-left-right', 'description' => 'مشاهده تاریخچه گردش اموال'],
        'organizational_assets' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'building', 'description' => 'استقرار و جابه‌جایی اموال در واحدها و سایت‌ها'],
        'asset_completeness' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'clipboard2-check', 'description' => 'کارتابل نواقص شناسنامه اموال'],
        'asset_types' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'tags', 'description' => 'انواع دارایی، دسته‌بندی، کد اموال و پلاک'],
        'asset_attributes' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'sliders', 'description' => 'ویژگی‌های شناسنامه اموال'],
        'asset_movement_requests' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'signpost-split', 'description' => 'درخواست جابه‌جایی، انتقال و عودت اموال'],
        'asset_repairs' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'tools', 'description' => 'ثبت و مدیریت تعمیر و نگهداری اموال'],
        'bulk_import' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'cloud-arrow-up', 'description' => 'ورود گروهی پرسنل و اموال با فایل Excel'],
        'initial_setup' => ['category' => 'اموال و دارایی‌ها', 'icon' => 'rocket-takeoff', 'description' => 'ثبت اولیه و گروهی موجودی اموال'],
        'reports' => ['category' => 'مالی و گزارش‌ها', 'icon' => 'bar-chart-line', 'description' => 'مرکز گزارش‌ها، نمودارها و خروجی Excel و PDF'],
        'inventory_requests' => ['category' => 'درخواست‌ها و کارتابل', 'icon' => 'inbox', 'description' => 'درخواست کالا از انبار و گردش تأیید آن'],
        'approvals' => ['category' => 'درخواست‌ها و کارتابل', 'icon' => 'clipboard-check', 'description' => 'کارتابل تأییدها و اقدام روی درخواست‌ها'],
        'specialist_approvals' => ['category' => 'درخواست‌ها و کارتابل', 'icon' => 'person-gear', 'description' => 'بررسی تخصصی موازی درخواست‌ها'],
        'asset_manager_requests' => ['category' => 'درخواست‌ها و کارتابل', 'icon' => 'person-check', 'description' => 'کارتابل مدیر اموال برای تکمیل شناسنامه'],
        'delivery_disputes' => ['category' => 'درخواست‌ها و کارتابل', 'icon' => 'exclamation-octagon', 'description' => 'مغایرت و اختلاف در تحویل کالا'],
        'final_warehouse_deliveries' => ['category' => 'درخواست‌ها و کارتابل', 'icon' => 'truck', 'description' => 'تحویل نهایی انبار و رسید تحویل'],
        'warehouse_recoveries' => ['category' => 'درخواست‌ها و کارتابل', 'icon' => 'arrow-counterclockwise', 'description' => 'اصلاح تخصیص انبار پس از رد تخصصی'],
        'task_center' => ['category' => 'درخواست‌ها و کارتابل', 'icon' => 'check2-square', 'description' => 'فهرست کارهای منتظر اقدام کاربر'],
        'operational_alerts' => ['category' => 'درخواست‌ها و کارتابل', 'icon' => 'exclamation-triangle', 'description' => 'هشدارهای عملیاتی و مغایرت‌های سامانه'],
        'warehouse_inventory' => ['category' => 'انبار و انبارگردانی', 'icon' => 'boxes', 'description' => 'موجودی انبارهای هر سایت'],
        'warehouse_accesses' => ['category' => 'انبار و انبارگردانی', 'icon' => 'key', 'description' => 'تعیین دسترسی کاربران به انبار سایت‌ها'],
        'stocktakes' => ['category' => 'انبار و انبارگردانی', 'icon' => 'clipboard-data', 'description' => 'انبارگردانی فیزیکی و رسیدگی مغایرت'],
        'sites' => ['category' => 'ساختار سازمانی', 'icon' => 'geo-alt', 'description' => 'سایت‌ها و ساختمان‌های شرکت'],
        'departments' => ['category' => 'ساختار سازمانی', 'icon' => 'diagram-2', 'description' => 'واحدها و بخش‌های سازمانی'],
        'locations' => ['category' => 'ساختار سازمانی', 'icon' => 'pin-map', 'description' => 'موقعیت‌های مکانی داخل سایت‌ها'],
        'employees' => ['category' => 'ساختار سازمانی', 'icon' => 'people', 'description' => 'پرسنل و اموال تحویلی به آن‌ها'],
        'users' => ['category' => 'مدیریت سیستم', 'icon' => 'person-badge', 'description' => 'حساب‌های کاربری سامانه'],
        'roles' => ['category' => 'مدیریت سیستم', 'icon' => 'shield-lock', 'description' => 'نقش‌ها و سطوح دسترسی'],
        'permissions' => ['category' => 'مدیریت سیستم', 'icon' => 'key', 'description' => 'اختیار تغییر سطح دسترسی نقش‌ها'],
        'workflows' => ['category' => 'مدیریت سیستم', 'icon' => 'diagram-3', 'description' => 'طراحی و انتشار گردش‌کارها'],
        'company_storage' => ['category' => 'مدیریت سیستم', 'icon' => 'hdd', 'description' => 'فضای ذخیره‌سازی فایل‌های شرکت'],
        'organization' => ['category' => 'مدیریت سیستم', 'icon' => 'buildings', 'description' => 'مدیریت ساختار سازمانی'],
    ];

    private const CATEGORY_ORDER = [
        'اموال و دارایی‌ها',
        'مالی و گزارش‌ها',
        'درخواست‌ها و کارتابل',
        'انبار و انبارگردانی',
        'ساختار سازمانی',
        'مدیریت سیستم',
    ];

    private const DISCOVERABLE_ACTIONS = [
        'view',
        'create',
        'edit',
        'delete',
        'manage',
        'transfer',
        'delivery',
        'return',
        'export',
        'submit',
        'act',
    ];

    public function sync(bool $grantAdmins = true): array
    {
        $names =
            $this->registeredNames();

        $created = [];
        $updated = [];

        foreach ($names as $name) {
            [$module, $action] =
                explode(
                    '.',
                    $name,
                    2
                );

            $displayName =
                $this->permissionLabel(
                    $name
                );

            $description =
                'دسترسی «'
                .$displayName
                .'» در سامانه';

            $existing =
                Permission::query()
                    ->where(
                        'name',
                        $name
                    )
                    ->first();

            if ($existing === null) {
                $permission =
                    Permission::query()
                        ->create([
                            'name' => $name,

                            'display_name' => $displayName,

                            'description' => $description,

                            'is_active' => true,
                        ]);

                $created[] =
                    (int) $permission->id;

                continue;
            }

            $dirty =
                $existing->display_name
                    !== $displayName
                ||
                $existing->description
                    !== $description
                ||
                $existing->is_active
                    !== true;

            if ($dirty) {
                $existing->update([
                    'display_name' => $displayName,

                    'description' => $description,

                    'is_active' => true,
                ]);

                $updated[] =
                    (int) $existing->id;
            }
        }

        /*
         * Super-admin itself bypasses role checks. System administrators and
         * each tenant's company administrator are the configuration owners;
         * keep their permission set complete when a module is introduced.
         * Feature entitlements and tenant scope continue to limit what a
         * company can actually use or see.
         */
        $allPermissionIds =
            Permission::query()
                ->where(
                    'is_active',
                    true
                )
                ->pluck('id')
                ->map(
                    fn ($id) => (int) $id
                )
                ->all();

        if ($grantAdmins) {
            Role::query()
                ->where(function ($query): void {
                    $query
                        ->where(function ($system): void {
                            $system
                                ->whereNull('company_id')
                                ->where('is_system', true)
                                ->where('name', 'admin');
                        })
                        ->orWhere('name', 'company_admin');
                })
                ->each(
                    function (Role $role) use (
                        $allPermissionIds
                    ): void {
                        $role->permissions()
                            ->syncWithoutDetaching(
                                $allPermissionIds
                            );
                    }
                );
        }

        return [
            'registered_names' => count($names),

            'created_count' => count($created),

            'updated_count' => count($updated),

            'created_ids' => $created,

            'updated_ids' => $updated,
        ];
    }

    public function registeredNames(): array
    {
        $names = [];

        foreach (
            self::CORE as $module => $actions
        ) {
            foreach ($actions as $action) {
                $names[] =
                    $module
                    .'.'
                    .$action;
            }
        }

        /*
         * Automatic discovery is intentionally conservative:
         * only real permission checks / navigation permission arguments
         * are discovered. Route names alone do NOT create permissions,
         * preventing fake controls that aren't enforced by code.
         */
        foreach (
            $this->discoverPermissionNames() as $name
        ) {
            $names[] =
                $name;
        }

        $names =
            array_values(
                array_unique(
                    $names
                )
            );

        sort($names);

        return $names;
    }

    public function groups(): Collection
    {
        $this->sync();

        return Permission::query()
            ->where(
                'is_active',
                true
            )
            ->orderBy('name')
            ->get()
            ->groupBy(
                fn (Permission $permission): string => explode(
                    '.',
                    $permission->name,
                    2
                )[0]
            );
    }

    /**
     * @return array<string, list<string>> granular permission => legacy permissions
     */
    public function legacyPermissionMap(): array
    {
        return self::LEGACY_MAP;
    }

    /**
     * Expand a legacy permission list with the granular permissions that
     * replaced it, so existing roles and demo definitions keep their access.
     *
     * @param  list<string>  $permissionNames
     * @return list<string>
     */
    public function expandLegacyPermissions(string $roleName, array $permissionNames): array
    {
        // A role with no permission at all had no legacy access to translate.
        // Do not hand it new permissions just because its technical name
        // matches a known role name from another company.
        if ($permissionNames === []) {
            return [];
        }

        $expanded = $permissionNames;

        foreach (self::LEGACY_MAP as $new => $legacy) {
            if (array_intersect($legacy, $permissionNames) !== []) {
                $expanded[] = $new;
            }
        }

        // The task center is a personal inbox; every active role had it.
        $expanded[] = 'task_center.view';

        $companyScope = in_array($roleName, self::COMPANY_SCOPE_ROLES, true)
            || in_array('assets.view_all', $permissionNames, true);

        if ($roleName !== 'employee' && $companyScope) {
            $expanded[] = 'operational_alerts.view';
        }

        return array_values(array_unique($expanded));
    }

    /**
     * Every active permission grouped for the modern access picker.
     *
     * @return list<array{category: string, icon: string, key: string, label: string, description: string, permissions: list<array{id: int, name: string, action: string, label: string, description: string}>}>
     */
    public function catalog(): array
    {
        $groups = $this->groups();
        $categories = [];

        foreach (self::CATEGORY_ORDER as $category) {
            $categories[$category] = [];
        }

        foreach ($groups as $module => $permissions) {
            $meta = self::MODULE_META[$module] ?? [
                'category' => 'سایر بخش‌ها',
                'icon' => 'grid',
                'description' => '',
            ];
            $category = $meta['category'];
            $categories[$category] ??= [];

            $actions = $permissions->map(function (Permission $permission): array {
                $action = explode('.', $permission->name, 2)[1] ?? '';

                return [
                    'id' => (int) $permission->id,
                    'name' => (string) $permission->name,
                    'action' => (string) $action,
                    'label' => self::ACTION_LABELS[$action] ?? $permission->display_name ?: $permission->name,
                    'description' => (string) ($permission->description ?? ''),
                ];
            })->values()->all();

            $categories[$category][] = [
                'category' => $category,
                'icon' => $meta['icon'],
                'key' => $module,
                'label' => $this->moduleLabel($module),
                'description' => $meta['description'],
                'permissions' => $actions,
            ];
        }

        $result = [];

        foreach ($categories as $category => $modules) {
            if ($modules === []) {
                continue;
            }

            usort($modules, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

            $result[] = [
                'category' => $category,
                'modules' => $modules,
            ];
        }

        return $result;
    }

    public function moduleLabel(
        string $module
    ): string {
        return
            self::MODULE_LABELS[$module]
            ?? str_replace(
                '_',
                ' ',
                $module
            );
    }

    public function permissionLabel(
        string $permissionName
    ): string {
        [$module, $action] =
            array_pad(
                explode(
                    '.',
                    $permissionName,
                    2
                ),
                2,
                ''
            );

        $moduleLabel =
            $this->moduleLabel(
                $module
            );

        $actionLabel =
            self::ACTION_LABELS[$action]
            ?? $action;

        return
            $actionLabel
            .' '
            .$moduleLabel;
    }

    private function discoverPermissionNames(): array
    {
        $roots = [
            app_path(),
            resource_path('views'),
        ];

        $allowedActions =
            implode(
                '|',
                array_map(
                    'preg_quote',
                    self::DISCOVERABLE_ACTIONS
                )
            );

        $names = [];

        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $iterator =
                new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator(
                        $root,
                        FilesystemIterator::SKIP_DOTS
                    )
                );

            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                $extension =
                    strtolower(
                        $file->getExtension()
                    );

                if (
                    ! in_array(
                        $extension,
                        ['php'],
                        true
                    )
                ) {
                    continue;
                }

                $content =
                    file_get_contents(
                        $file->getPathname()
                    );

                if ($content === false) {
                    continue;
                }

                /*
                 * Explicit hasPermission('module.action')
                 */
                preg_match_all(
                    '/hasPermission\s*\(\s*[\'"]([a-z][a-z0-9_]*\.(?:'
                    .$allowedActions
                    .'))[\'"]\s*\)/i',
                    $content,
                    $matches
                );

                foreach (
                    $matches[1] ?? [] as $name
                ) {
                    $names[] =
                        strtolower(
                            $name
                        );
                }

                /*
                 * Common associative permission metadata:
                 * 'permission' => 'module.action'
                 */
                preg_match_all(
                    '/[\'"]permission[\'"]\s*=>\s*[\'"]([a-z][a-z0-9_]*\.(?:'
                    .$allowedActions
                    .'))[\'"]/i',
                    $content,
                    $matches
                );

                foreach (
                    $matches[1] ?? [] as $name
                ) {
                    $names[] =
                        strtolower(
                            $name
                        );
                }

                /*
                 * NavigationService push(...) convention:
                 * final argument is the actual permission.
                 */
                preg_match_all(
                    '/\$this->push\s*\((?:(?!\);)[\s\S]){0,800}?[\'"]([a-z][a-z0-9_]*\.(?:'
                    .$allowedActions
                    .'))[\'"]\s*\);/i',
                    $content,
                    $matches
                );

                foreach (
                    $matches[1] ?? [] as $name
                ) {
                    $names[] =
                        strtolower(
                            $name
                        );
                }
            }
        }

        return
            array_values(
                array_unique(
                    $names
                )
            );
    }
}
