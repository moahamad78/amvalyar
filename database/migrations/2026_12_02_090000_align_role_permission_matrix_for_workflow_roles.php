<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Align the role matrix with the approval workflows that are already live.
     *
     * - chief_asset_keeper owns the ASSET-MANAGER step but could not open the
     *   completeness queue or the asset-manager cartable.
     * - employee is the resolved actor of REQUESTER-RECEIPT but had no
     *   approval permission, so the final receipt step was unreachable.
     * - Roles holding a movement operation (transfer/return/disposal) could
     *   not submit the corresponding movement request, and the roles that
     *   could submit one had no operation permission at all.
     *
     * Grants are additive and idempotent; each role keeps every permission it
     * already had.
     */
    private const GRANTS = [
        'chief_asset_keeper' => [
            'assets.delete',
            'asset_completeness.view',
            'asset_movement_requests.view',
            'asset_movement_requests.create',
        ],
        'factory_manager' => [
            'asset_movement_requests.view',
            'asset_movement_requests.create',
        ],
        'warehouse_supervisor' => [
            'asset_movement_requests.view',
            'asset_movement_requests.create',
        ],
        'unit_manager' => [
            'assets.transfer',
            'assets.return',
        ],
        'employee' => [
            'approvals.view',
            'approvals.act',
            'assets.transfer',
            'assets.return',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions') || ! Schema::hasTable('role_permissions')) {
            return;
        }

        $wanted = array_values(array_unique(array_merge(...array_values(self::GRANTS))));

        $permissionIds = Permission::query()
            ->where('is_active', true)
            ->whereIn('name', $wanted)
            ->pluck('id', 'name');

        foreach (self::GRANTS as $roleName => $permissionNames) {
            $ids = $permissionIds
                ->only($permissionNames)
                ->values()
                ->all();

            if ($ids === []) {
                continue;
            }

            Role::withoutGlobalScopes()
                ->where('name', $roleName)
                ->each(function (Role $role) use ($ids): void {
                    $role->permissions()->syncWithoutDetaching($ids);
                });
        }
    }

    public function down(): void
    {
        // The live approval workflows depend on these grants; rolling this
        // migration back must not lock requesters or the asset keeper out.
    }
};
