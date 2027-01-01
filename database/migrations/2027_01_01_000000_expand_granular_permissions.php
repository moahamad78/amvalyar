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
     * had through the legacy permissions of its own company.
     *
     * Roles are processed company by company, so permissions granted from
     * legacy mappings never leak to roles of another company. Roles with no
     * legacy permission, and global admin roles, are not auto-granted.
     */
    public function up(): void
    {
        $registry = app(PermissionRegistryService::class);
        // Register the new permission names without the global admin auto-grant.
        $registry->sync(false);

        $permissionIds = Permission::query()
            ->where('is_active', true)
            ->pluck('id', 'name');

        Role::withoutGlobalScopes()
            ->orderBy('company_id')
            ->get()
            ->groupBy(fn (Role $role): string => $role->company_id === null ? 'system' : (string) $role->company_id)
            ->each(function ($companyRoles) use ($registry, $permissionIds): void {
                // Legacy permissions considered for this company only.
                $companyPermissions = $companyRoles
                    ->flatMap(fn (Role $role): array => $role->permissions()->pluck('permissions.name')->all())
                    ->unique()
                    ->values()
                    ->all();

                foreach ($companyRoles as $role) {
                    $current = array_values(array_intersect(
                        $role->permissions()->pluck('permissions.name')->all(),
                        $companyPermissions
                    ));

                    $expanded = $registry->expandLegacyPermissions((string) $role->name, $current);
                    $ids = $permissionIds->only($expanded)->values()->all();

                    if ($ids !== []) {
                        $role->permissions()->syncWithoutDetaching($ids);
                    }
                }
            });
    }

    public function down(): void
    {
        // Permissions stay in the registry; revoking them could remove access
        // from roles that an administrator granted them to on purpose.
    }
};
