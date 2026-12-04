<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A manager can be the requester of an inventory request without holding
     * the employee role that owns `inventory_requests.*`. The request list is
     * already scoped to the signed-in requester for every non-super-admin, so
     * a read-only grant lets that person follow their own request without
     * exposing anyone else's.
     *
     * Additive and idempotent: every role keeps its existing permissions.
     */
    private const GRANTS = [
        'commercial_manager' => [
            'inventory_requests.view',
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
        // Requesters must keep visibility of their own requests after a
        // rollback; removing the grant would reopen the same dead end.
    }
};
