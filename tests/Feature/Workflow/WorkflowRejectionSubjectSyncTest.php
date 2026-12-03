<?php

declare(strict_types=1);

namespace Tests\Feature\Workflow;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetMovementRequest;
use App\Models\AssetTransaction;
use App\Models\Company;
use App\Models\Employee;
use App\Models\InventoryRequest;
use App\Models\InventoryRequestAllocation;
use App\Models\InventoryRequestItem;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use App\Services\WorkflowRuntimeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class WorkflowRejectionSubjectSyncTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rejecting_a_movement_workflow_closes_its_request_without_touching_the_asset(): void
    {
        [$company, $user, $employee] = $this->actors('MOVE');
        $asset = $this->asset($company, 'assigned', 'MOVE');

        $movement = AssetMovementRequest::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_id' => $asset->id,
            'movement_type' => AssetMovementRequest::TYPE_RETURN,
            'requested_by_user_id' => $user->id,
            'requested_by_employee_id' => $employee->id,
            'status' => AssetMovementRequest::STATUS_SUBMITTED,
            'reason' => 'Rejection sync test',
            'submitted_at' => now(),
        ]);

        $workflow = $this->workflow($company, 'asset_return', 'MOVE');

        $instance = app(WorkflowRuntimeService::class)->start(
            $workflow,
            $employee,
            $user,
            AssetMovementRequest::class,
            $movement->id
        );

        $movement->update(['workflow_instance_id' => $instance->id]);

        $instance = app(WorkflowRuntimeService::class)->reject(
            $instance,
            $employee,
            $user,
            'Rejected by manager'
        );

        $movement->refresh();
        $asset->refresh();

        $this->assertSame('rejected', $instance->status);
        $this->assertSame(AssetMovementRequest::STATUS_REJECTED, $movement->status);
        $this->assertSame('assigned', $asset->status);
        $this->assertSame(
            0,
            AssetTransaction::withoutGlobalScopes()->where('asset_id', $asset->id)->count()
        );
    }

    public function test_rejecting_an_inventory_workflow_releases_reservations_and_closes_the_request(): void
    {
        [$company, $user, $employee] = $this->actors('INV');
        $asset = $this->asset($company, 'warehouse', 'INV');

        $inventoryRequest = InventoryRequest::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'request_number' => 'REJ-INV-' . uniqid(),
            'requester_user_id' => $user->id,
            'requester_employee_id' => $employee->id,
            'status' => 'in_approval',
            'priority' => 'normal',
            'submitted_at' => now(),
        ]);

        $item = InventoryRequestItem::query()->create([
            'inventory_request_id' => $inventoryRequest->id,
            'item_name' => 'Rejection sync item',
            'requested_quantity' => 1,
            'approved_quantity' => 1,
            'status' => 'approved',
            'sort_order' => 10,
        ]);

        $allocation = InventoryRequestAllocation::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'inventory_request_id' => $inventoryRequest->id,
            'inventory_request_item_id' => $item->id,
            'asset_id' => $asset->id,
            'status' => 'reserved',
            'reserved_at' => now(),
        ]);

        $workflow = $this->workflow($company, 'inventory_request', 'INV');

        $instance = app(WorkflowRuntimeService::class)->start(
            $workflow,
            $employee,
            $user,
            InventoryRequest::class,
            $inventoryRequest->id
        );

        $inventoryRequest->update(['workflow_instance_id' => $instance->id]);

        $instance = app(WorkflowRuntimeService::class)->reject(
            $instance,
            $employee,
            $user,
            'Rejected inventory request'
        );

        $inventoryRequest->refresh();
        $allocation->refresh();
        $asset->refresh();

        $this->assertSame('rejected', $instance->status);
        $this->assertSame('rejected', $inventoryRequest->status);
        $this->assertNotNull($inventoryRequest->rejected_at);
        $this->assertSame('released', $allocation->status);
        $this->assertNotNull($allocation->released_at);
        $this->assertSame('warehouse', $asset->status);
    }

    private function actors(string $suffix): array
    {
        $company = Company::withoutGlobalScopes()->create([
            'name' => 'Rejection Sync Company ' . $suffix . ' ' . uniqid(),
            'code' => 'RSY-' . $suffix . '-' . strtoupper(substr(uniqid(), -6)),
            'is_active' => true,
        ]);

        $user = User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Rejection Sync User ' . $suffix,
            'username' => 'rejection-sync-' . strtolower($suffix) . '-' . uniqid(),
            'email' => 'rejection-sync-' . strtolower($suffix) . '-' . uniqid() . '@example.test',
            'password' => bcrypt('secret'),
            'is_active' => true,
            'is_super_admin' => false,
        ]);

        $employee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'personnel_code' => 'RSYE-' . $suffix . '-' . strtoupper(substr(uniqid(), -6)),
            'display_name' => 'Rejection Sync Employee ' . $suffix,
            'is_active' => true,
        ]);

        return [$company, $user, $employee];
    }

    private function asset(Company $company, string $status, string $suffix): Asset
    {
        $category = AssetCategory::withoutGlobalScopes()->create([
            'name' => 'Rejection Sync Category ' . $suffix . ' ' . uniqid(),
            'code' => 'RSYC-' . strtoupper(substr(uniqid(), -8)),
            'is_active' => true,
        ]);

        return Asset::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'inventory_code' => 'RSY-INV-' . uniqid(),
            'asset_code' => 'RSY-' . $suffix . '-' . uniqid(),
            'title' => 'Rejection Sync Asset',
            'status' => $status,
            'is_active' => true,
        ]);
    }

    private function workflow(Company $company, string $processType, string $suffix): Workflow
    {
        $workflow = Workflow::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Rejection Sync Workflow ' . $suffix,
            'code' => 'RSY-WF-' . $suffix . '-' . strtoupper(substr(uniqid(), -6)),
            'process_type' => $processType,
            'description' => 'Rejection sync test',
            'is_active' => true,
            'is_default' => true,
            'version' => 1,
        ]);

        WorkflowStep::query()->create([
            'workflow_id' => $workflow->id,
            'name' => 'Requester approval',
            'code' => 'RSY-APPROVAL',
            'step_type' => 'approval',
            'approver_type' => 'requester',
            'approver_reference_id' => null,
            'sort_order' => 10,
            'is_required' => true,
            'is_active' => true,
            'rejection_action' => 'terminate',
        ]);

        return $workflow;
    }
}
