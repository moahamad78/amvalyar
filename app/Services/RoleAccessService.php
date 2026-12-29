<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class RoleAccessService
{
    public function scope(User $user): string
    {
        if ($user->hasRole('employee')) {
            return 'self';
        }
        if ($user->isSuperAdmin()) {
            return 'company';
        }
        if (! $user->role?->is_active) {
            return 'self';
        }
        // Warehouse roles are intentionally constrained by their explicit
        // site-warehouse assignment, even if an old role accidentally still
        // carries view_all from an earlier setup.
        if (in_array($user->role?->name, ['warehouse_manager', 'warehouse_supervisor'], true)) {
            return 'warehouse';
        }
        if ($user->hasPermission('assets.view_all')) {
            return 'company';
        }

        return match ($user->role?->name) {
            'admin', 'company_admin', 'finance_manager', 'accounting_head', 'inspection_head', 'ceo', 'asset_manager', 'chief_asset_keeper', 'warehouse_manager', 'warehouse_supervisor' => 'company',
            'unit_manager', 'engineering_head', 'production_planning_head', 'production_head', 'qc_rnd_head', 'administrative_head', 'factory_manager', 'commercial_manager', 'hr_manager', 'systems_manager' => 'department',
            default => 'self',
        };
    }

    public function financial(User $user): bool
    {
        return $user->isSuperAdmin() || ($user->role?->is_active && in_array($user->role?->name, ['admin', 'company_admin', 'finance_manager', 'accounting_head', 'ceo'], true))
            || $user->hasPermission('assets.financial');
    }

    /**
     * Viewing financial values and changing the accounting source record are
     * intentionally separate privileges. Executives and tenant administrators
     * may need visibility without being allowed to rewrite acquisition values.
     */
    public function financialEdit(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->role?->is_active && in_array($user->role?->name, [
                'finance_manager',
                'accounting_head',
            ], true))
            || ($user->role?->is_active && $user->role->hasPermission('assets.financial_edit'));
    }

    /**
     * Each user sees their own part of the organizational chart:
     * their department and its sub-departments, their site(s), and the
     * employees in those departments or under them in the manager chain.
     *
     * Returns null when the user may see the whole company.
     *
     * @return array{department_ids: list<int>, employee_ids: list<int>, site_ids: list<int>}|null
     */
    public function organizationScope(User $user): ?array
    {
        $scope = $this->scope($user);
        if ($scope === 'company') {
            return null;
        }

        if ($scope === 'warehouse') {
            $siteIds = app(WarehouseSiteAccessService::class)
                ->siteIds($user, 'view')
                ->map(fn ($id): int => (int) $id)
                ->values();
            $employees = Employee::withoutGlobalScopes()
                ->where('company_id', $user->company_id)
                ->whereIn('site_id', $siteIds)
                ->get(['id', 'department_id', 'site_id']);
            $profiles = Employee::withoutGlobalScopes()
                ->where('company_id', $user->company_id)
                ->where('user_id', $user->id)
                ->get(['id', 'department_id', 'site_id']);

            return [
                'department_ids' => $employees->pluck('department_id')->filter()->map(fn ($id): int => (int) $id)
                    ->merge($profiles->pluck('department_id')->filter()->map(fn ($id): int => (int) $id))
                    ->unique()->values()->all(),
                'employee_ids' => $employees->pluck('id')->map(fn ($id): int => (int) $id)
                    ->merge($profiles->pluck('id')->map(fn ($id): int => (int) $id))
                    ->unique()->values()->all(),
                'site_ids' => $siteIds->all(),
            ];
        }

        $companyEmployees = Employee::withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->get(['id', 'user_id', 'department_id', 'site_id', 'manager_employee_id']);
        $profileIds = $companyEmployees->where('user_id', $user->id)->pluck('id')
            ->map(fn ($id): int => (int) $id)->values();

        $departments = Department::withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->get(['id', 'parent_id']);
        $departmentIds = $companyEmployees->whereIn('id', $profileIds)->pluck('department_id')
            ->filter()->map(fn ($id): int => (int) $id)->unique()->values();

        // Include all sub-departments of the user's department.
        $queue = $departmentIds->all();
        while ($queue !== []) {
            $currentId = array_shift($queue);
            foreach ($departments->where('parent_id', $currentId) as $child) {
                $childId = (int) $child->id;
                if (! $departmentIds->contains($childId)) {
                    $departmentIds->push($childId);
                    $queue[] = $childId;
                }
            }
        }

        // Include employees in those departments and everyone below the user
        // in the manager chain.
        $employeeIds = $companyEmployees->whereIn('department_id', $departmentIds)->pluck('id')
            ->map(fn ($id): int => (int) $id)->merge($profileIds)->unique()->values();
        $queue = $profileIds->all();
        while ($queue !== []) {
            $currentId = array_shift($queue);
            foreach ($companyEmployees->where('manager_employee_id', $currentId) as $subordinate) {
                $subordinateId = (int) $subordinate->id;
                if (! $employeeIds->contains($subordinateId)) {
                    $employeeIds->push($subordinateId);
                    $queue[] = $subordinateId;
                }
            }
        }

        $siteIds = $companyEmployees->whereIn('id', $employeeIds)->pluck('site_id')
            ->filter()->map(fn ($id): int => (int) $id)->unique()->values();

        return [
            'department_ids' => $departmentIds->map(fn ($id): int => (int) $id)->values()->all(),
            'employee_ids' => $employeeIds->map(fn ($id): int => (int) $id)->values()->all(),
            'site_ids' => $siteIds->all(),
        ];
    }

    public function constrainAssets(Builder $query, User $user): void
    {
        $scope = $this->scope($user);
        if ($scope === 'company') {
            return;
        }
        $organization = $this->organizationScope($user);
        if ($organization === null) {
            return;
        }
        if ($scope === 'warehouse') {
            $query->where($query->qualifyColumn('status'), 'warehouse')
                ->where($query->qualifyColumn('custody_type'), AssetCustodyService::TYPE_WAREHOUSE)
                ->whereIn($query->qualifyColumn('current_site_id'), $organization['site_ids']);
            return;
        }
        $employees = $organization['employee_ids'];
        $departments = $organization['department_ids'];
        $sites = $organization['site_ids'];
        $query->where(function (Builder $visible) use ($query, $user, $employees, $departments, $sites): void {
            $visible->where($query->qualifyColumn('custody_user_id'), $user->id);
            if ($employees !== []) {
                $visible->orWhereIn($query->qualifyColumn('custody_employee_id'), $employees);
            }
            if ($departments !== []) {
                $visible->orWhereIn($query->qualifyColumn('custody_department_id'), $departments);
            }
            if ($sites !== []) {
                $visible->orWhereIn($query->qualifyColumn('current_site_id'), $sites);
            }
        });
    }
}
