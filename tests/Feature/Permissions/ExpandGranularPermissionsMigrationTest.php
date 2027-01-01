<?php

declare(strict_types=1);

namespace Tests\Feature\Permissions;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ExpandGranularPermissionsMigrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_migration_only_expands_roles_inside_their_own_company(): void
    {
        // Permission names exist before the migration runs, as on a live install.
        app(PermissionRegistryService::class)->sync(false);

        $companyA = $this->company('A');
        $companyB = $this->company('B');

        $roleA = $this->role($companyA, 'unit_manager', ['assets.view', 'approvals.view']);
        $roleBEmpty = $this->role($companyB, 'unit_manager', []);
        $roleBAdminEmpty = $this->role($companyB, 'company_admin', []);
        $roleBViewer = $this->role($companyB, 'custom_viewer_'.Str::lower(Str::random(5)), ['assets.view']);

        $migration = require database_path('migrations/2027_01_01_000000_expand_granular_permissions.php');
        $migration->up();

        $names = fn (Role $role): array => $role->permissions()->pluck('permissions.name')->sort()->values()->all();

        // Company A role keeps its legacy access through the new permissions.
        $namesA = $names($roleA);
        self::assertContains('asset_transactions.view', $namesA);
        self::assertContains('organizational_assets.view', $namesA);
        self::assertContains('specialist_approvals.view', $namesA);
        self::assertContains('final_warehouse_deliveries.view', $namesA);
        self::assertContains('warehouse_recoveries.view', $namesA);
        self::assertContains('task_center.view', $namesA);
        self::assertContains('operational_alerts.view', $namesA);

        // Roles of company B without legacy permissions get nothing new, even
        // when their technical name matches a known role or company_admin.
        self::assertSame([], $names($roleBEmpty));
        self::assertSame([], $names($roleBAdminEmpty));

        // A company B role with only assets.view gets only the mapped
        // permissions for that role, not approval/alerts permissions.
        $namesBViewer = $names($roleBViewer);
        self::assertContains('asset_transactions.view', $namesBViewer);
        self::assertContains('organizational_assets.view', $namesBViewer);
        self::assertContains('task_center.view', $namesBViewer);
        self::assertNotContains('operational_alerts.view', $namesBViewer);
        self::assertNotContains('specialist_approvals.view', $namesBViewer);
        self::assertNotContains('final_warehouse_deliveries.view', $namesBViewer);
        self::assertNotContains('warehouse_recoveries.view', $namesBViewer);
        self::assertNotContains('asset_manager_requests.view', $namesBViewer);
        self::assertNotContains('bulk_import.manage', $namesBViewer);
    }

    private function company(string $label): Company
    {
        $key = strtolower($label).'-'.Str::lower(Str::random(8));

        return Company::withoutGlobalScopes()->create([
            'name' => 'Company '.$label.' '.$key,
            'code' => 'C-'.strtoupper($key),
            'status' => 'active',
            'plan' => 'basic',
            'max_users' => 20,
            'max_assets' => 50,
        ]);
    }

    /**
     * @param  list<string>  $permissionNames
     */
    private function role(Company $company, string $name, array $permissionNames): Role
    {
        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => $name,
            'display_name' => $name,
            'is_active' => true,
            'is_system' => false,
        ]);

        $ids = Permission::query()
            ->whereIn('name', $permissionNames)
            ->pluck('id')
            ->all();

        if ($ids !== []) {
            $role->permissions()->sync($ids);
        }

        return $role;
    }
}
