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
     * already limited to the signed-in requester for every non-super-admin,
     * so one read-only grant lets that person follow their own request.
     *
     * Additive and idempotent: the role keeps every permission it had.
     */
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions') || ! Schema::hasTable('role_permissions')) {
            return;
        }

        $permissionId = Permission::query()
            ->where('is_active', true)
            ->where('name', 'inventory_requests.view')
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        Role::withoutGlobalScopes()
            ->where('name', 'commercial_manager')
            ->each(
                fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permissionId])
            );
    }

    public function down(): void
    {
        // Requesters must keep visibility of their own requests after a
        // rollback; removing the grant would reopen the same dead end.
    }
};
