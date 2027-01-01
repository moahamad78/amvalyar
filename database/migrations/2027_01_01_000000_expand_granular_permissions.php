<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionRegistryService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Add granular permissions for sections that were added after the first
     * access page and give every existing role the same effective access it
     * had through the legacy permissions.
     */
    public function up(): void
    {
        $registry = app(PermissionRegistryService::class);
        $registry->sync();

        $permissionIds = Permission::query()
            ->where('is_active', true)
            ->pluck('id', 'name');

        Role::withoutGlobalScopes()->each(function (Role $role) use ($registry, $permissionIds): void {
            $current = $role->permissions()->pluck('permissions.name')->all();
            $expanded = $registry->expandLegacyPermissions((string) $role->name, $current);
            $ids = $permissionIds->only($expanded)->values()->all();

            if ($ids !== []) {
                $role->permissions()->syncWithoutDetaching($ids);
            }
        });
    }

    public function down(): void
    {
        // Permissions stay in the registry; revoking them could remove access
        // from roles that an administrator granted them to on purpose.
    }
};
